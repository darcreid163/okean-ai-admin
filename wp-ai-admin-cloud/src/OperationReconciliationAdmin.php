<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/**
 * Operator-only UI for reviewing and reconciling uncertain MCP requests.
 *
 * The page never redispatches a request. Operators must inspect an independent
 * receipt outside this screen and provide its SHA-256 plus an evidence note.
 */
final class OperationReconciliationAdmin {
    private const PAGE = 'wpai-cloud-operation-reconciliation';

    public static function boot(): void {
        add_action('admin_menu',[self::class,'menu']);
        add_action('admin_post_wpai_cloud_operation_ledger',[self::class,'lookup']);
        add_action('admin_post_wpai_cloud_operation_reconcile',[self::class,'reconcile']);
    }

    public static function menu(): void {
        add_submenu_page(
            'wpai-cloud',
            'Сверка операций MCP',
            'Сверка операций MCP',
            'manage_options',
            self::PAGE,
            [self::class,'page']
        );
    }

    private static function redirect(array $args=[]): void {
        $url=add_query_arg(['page'=>self::PAGE]+$args,admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    private static function posted(string $name,int $max=2048): string {
        $value=$_POST[$name]??'';
        if(!is_string($value)||strlen($value)>$max) throw new Fault('invalid_form_input');
        return trim(wp_unslash($value));
    }

    private static function validOwner(string $owner): string {
        if(!preg_match('/^[0-9]{1,20}$/D',$owner)||(int)$owner<=0) throw new Fault('invalid_account_owner');
        return $owner;
    }

    public static function lookup(): void {
        if(!current_user_can('manage_options')) wp_die('Недостаточно прав.','',['response'=>403]);
        check_admin_referer('wpai_cloud_operation_ledger');
        try {
            $owner=self::validOwner(self::posted('owner',20));
            // operatorCore() enforces manage_options and works even when public MCP is disabled.
            WordPress::operatorCore()->ledger($owner,100);
            self::redirect(['owner'=>$owner,'notice'=>'loaded']);
        } catch(Fault $e) {
            self::redirect(['notice'=>sanitize_key($e->reason)]);
        } catch(\\Throwable $e) {
            self::redirect(['notice'=>'ledger_unavailable']);
        }
    }

    public static function reconcile(): void {
        if(!current_user_can('manage_options')) wp_die('Недостаточно прав.','',['response'=>403]);
        check_admin_referer('wpai_cloud_operation_reconcile');
        try {
            $owner=self::validOwner(self::posted('owner',20));
            $key=self::posted('request_key',64);
            if(!preg_match('/^[a-f0-9]{64}$/D',$key)) throw new Fault('invalid_request_key');
            $outcome=self::posted('outcome',16);
            if(!in_array($outcome,['succeeded','failed'],true)) throw new Fault('invalid_reconciliation_outcome');
            $note=self::posted('evidence_note',2000);
            $receipt=self::posted('receipt_sha256',64);
            if(strlen($note)<20||!preg_match('/^[a-f0-9]{64}$/D',$receipt)) throw new Fault('operator_receipt_evidence_required');
            $confirmation=self::posted('confirmation',80);
            $expected='RECONCILE '.substr($key,0,12);
            if(!hash_equals($expected,$confirmation)) throw new Fault('operator_confirmation_mismatch');
            $result=WordPress::operatorCore()->reconcile(
                (string)get_current_user_id(),
                $owner,
                $key,
                $outcome,
                ['note'=>$note,'receipt_sha256'=>$receipt],
                time()
            );
            Diagnostics::record('notice','billing','mcp_request_reconciled',$outcome);
            self::redirect(['owner'=>$owner,'notice'=>'reconciled','outcome'=>$outcome,'request'=>substr($key,0,12)]);
        } catch(Fault $e) {
            Diagnostics::record('warning','billing','mcp_reconciliation_rejected',$e->reason);
            self::redirect(['owner'=>isset($owner)?$owner:'','notice'=>sanitize_key($e->reason)]);
        } catch(\\Throwable $e) {
            Diagnostics::record('critical','billing','mcp_reconciliation_failed','operator_reconciliation_unavailable');
            self::redirect(['owner'=>isset($owner)?$owner:'','notice'=>'reconciliation_unavailable']);
        }
    }

    private static function notice(): void {
        $code=isset($_GET['notice'])?sanitize_key(wp_unslash($_GET['notice'])):'';
        if($code==='') return;
        $success=in_array($code,['loaded','reconciled'],true);
        $class=$success?'notice-success':($code==='request_not_reconcilable'?'notice-warning':'notice-error');
        $messages=[
            'loaded'=>'Журнал загружен. Ни одна операция не запускалась и не изменялась.',
            'reconciled'=>'Результат сверки записан. Запрос не отправлялся повторно.',
            'request_not_reconcilable'=>'Запрос уже не находится в состоянии, допускающем сверку. Повторный запуск запрещён.',
            'operator_receipt_evidence_required'=>'Не хватает доказательств: пояснение (не менее 20 символов) и SHA-256 квитанции обязательны.',
            'operator_confirmation_mismatch'=>'Фраза подтверждения не совпадает.',
            'request_outcome_pending_reconciliation'=>'Исход запроса ещё не установлен. Повторять его нельзя.',
            'ledger_unavailable'=>'Журнал операций сейчас недоступен.',
            'reconciliation_unavailable'=>'Не удалось выполнить сверку. Проверьте диагностику Cloud Core.',
            'invalid_account_owner'=>'Некорректный ID аккаунта.',
            'account_unavailable'=>'Аккаунт не найден.',
        ];
        $message=$messages[$code]??('Операция остановлена: '.$code);
        echo '<div class="notice '.esc_attr($class).'"><p>'.esc_html($message);
        if($code==='reconciled'&&isset($_GET['outcome'])) echo ' Итог: <code>'.esc_html(sanitize_key(wp_unslash($_GET['outcome']))).'</code>.';
        echo '</p></div>';
    }

    public static function page(): void {
        if(!current_user_can('manage_options')) return;
        nocache_headers();
        echo '<div class="wrap"><h1>Сверка неопределённых операций MCP</h1>';
        echo '<p>Инструмент предназначен для ручного урегулирования запросов со статусом <code>uncertain</code>. Сначала проверьте фактический результат на целевом сайте и соберите независимую квитанцию. Эта страница не повторяет запросы, не выполняет Apply и не определяет исход автоматически.</p>';
        self::notice();
        echo '<h2>1. Найти журнал аккаунта</h2>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('wpai_cloud_operation_ledger');
        echo '<input type="hidden" name="action" value="wpai_cloud_operation_ledger">';
        echo '<label>ID аккаунта Cloud Core <input name="owner" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" required value="'.esc_attr(isset($_GET['owner'])?sanitize_text_field(wp_unslash($_GET['owner'])):'').'"></label> ';
        echo '<button type="submit" class="button button-primary">Загрузить последние 100 запросов</button></form>';

        $owner=isset($_GET['owner'])?sanitize_text_field(wp_unslash($_GET['owner'])):'';
        if($owner!==''&&preg_match('/^[0-9]{1,20}$/D',$owner)&&(int)$owner>0) {
            try {
                $rows=WordPress::operatorCore()->ledger($owner,100);
                $uncertain=array_values(array_filter($rows,static fn($row)=>($row['state']??'')==='uncertain'));
                echo '<h2>2. Неопределённые запросы аккаунта <code>'.esc_html($owner).'</code></h2>';
                echo '<p>Всего записей в выборке: '.count($rows).' · Неопределённых: '.count($uncertain).'. В выборку входят последние 100 запросов.</p>';
                if(!$uncertain) {
                    echo '<div class="notice notice-info"><p>Неопределённых запросов в этой выборке нет. Это не доказывает отсутствие старых записей за пределами последних 100 запросов.</p></div>';
                } else {
                    echo '<table class="widefat striped"><thead><tr><th>Создан</th><th>Сайт</th><th>Инструмент</th><th>Request key</th><th>Состояние</th><th>Сверка</th></tr></thead><tbody>';
                    foreach($uncertain as $row) {
                        $key=(string)($row['request_key']??'');
                        if(!preg_match('/^[a-f0-9]{64}$/D',$key)) continue;
                        $site=(string)($row['site_id']??'');
                        $tool=(string)($row['tool']??'');
                        $created=(string)($row['created_at']??'');
                        $prefix=substr($key,0,12);
                        echo '<tr><td><code>'.esc_html($created).'</code></td><td><code>'.esc_html($site).'</code></td><td><code>'.esc_html($tool).'</code></td><td><code title="'.esc_attr($key).'">'.esc_html($prefix).'…</code></td><td><strong>uncertain</strong></td><td>';
                        echo '<details><summary>Открыть ручную сверку</summary>';
                        echo '<p>Ключ запроса: <code>'.esc_html($key).'</code></p>';
                        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                        wp_nonce_field('wpai_cloud_operation_reconcile');
                        echo '<input type="hidden" name="action" value="wpai_cloud_operation_reconcile">';
                        echo '<input type="hidden" name="owner" value="'.esc_attr($owner).'">';
                        echo '<input type="hidden" name="request_key" value="'.esc_attr($key).'">';
                        echo '<p><label>Подтверждённый результат <select name="outcome" required><option value="">Выберите</option><option value="succeeded">Операция выполнена</option><option value="failed">Операция не выполнена</option></select></label></p>';
                        echo '<p><label>Независимые доказательства (20–2000 символов)<br><textarea name="evidence_note" minlength="20" maxlength="2000" rows="4" cols="64" required></textarea></label></p>';
                        echo '<p><label>SHA-256 внешней квитанции / доказательства<br><input name="receipt_sha256" pattern="[a-f0-9]{64}" minlength="64" maxlength="64" required size="68"></label></p>';
                        echo '<p><label>Для подтверждения введите <code>RECONCILE '.esc_html($prefix).'</code><br><input name="confirmation" required autocomplete="off"></label></p>';
                        echo '<p><button type="submit" class="button button-secondary">Зафиксировать результат сверки</button></p>';
                        echo '</form></details></td></tr>';
                    }
                    echo '</tbody></table>';
                }
            } catch(Fault $e) {
                echo '<div class="notice notice-error"><p>'.esc_html($e->reason).'</p></div>';
            } catch(\\Throwable $e) {
                echo '<div class="notice notice-error"><p>Журнал недоступен. Проверьте диагностику Cloud Core.</p></div>';
            }
        }
        echo '<hr><h2>Правила безопасности</h2><ul>';
        echo '<li>Доступ только для пользователей WordPress с правом <code>manage_options</code>.</li>';
        echo '<li>Все действия защищены WordPress nonce и дополнительной фразой подтверждения с префиксом ключа запроса.</li>';
        echo '<li>Результат фиксируется только после независимой проверки. SHA-256 — контрольный отпечаток квитанции, а не замена самой квитанции.</li>';
        echo '<li>Сверка не повторяет MCP-вызов. После фиксации результата повторный вызов того же ключа вернёт сохранённую квитанцию.</li>';
        echo '<li>Для запроса, который ещё выполняется, Core откажет в сверке; дождитесь завершения или используйте отдельную проверку фактического состояния сайта.</li>';
        echo '</ul></div>';
    }
}
