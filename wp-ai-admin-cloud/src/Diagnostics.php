<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/**
 * Bounded, privacy-safe Cloud Core diagnostics.
 *
 * Stores event metadata only. Never accepts request bodies, credentials,
 * exception messages, stack traces, SQL, or arbitrary context values.
 */
final class Diagnostics {
    private const TABLE_SUFFIX = 'wpai_cloud_diagnostics';
    private const RETENTION_DAYS = 30;
    private const MAX_ROWS = 100000;
    private static string $incident = '';
    private static string $correlation = '';
    private static bool $booted = false;

    public static function boot(): void {
        if (self::$booted) return;
        self::$booted = true;
        self::$incident = 'wpai-'.str_replace('-','',wp_generate_uuid4());
        self::$correlation = bin2hex(random_bytes(16));
        add_action('admin_menu',[self::class,'menu'],90);
        add_action('shutdown',[self::class,'shutdown'],PHP_INT_MAX);
        add_action('init',[self::class,'ensureSchedule'],20);
        add_action('wpai_cloud_diagnostics_cleanup',[self::class,'cleanup']);
        self::record('info','runtime','request_started','',0);
    }

    public static function incident(): string {
        if (self::$incident==='') self::$incident='wpai-'.str_replace('-','',wp_generate_uuid4());
        return self::$incident;
    }

    public static function correlation(): string {
        if (self::$correlation==='') self::$correlation=bin2hex(random_bytes(16));
        return self::$correlation;
    }

    public static function record(string $level,string $component,string $event,string $code='',int $durationMs=0): void {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        $allowedLevels=['debug','info','notice','warning','error','critical'];
        $level=in_array($level,$allowedLevels,true)?$level:'notice';
        $component=self::token($component,40);
        $event=self::token($event,64);
        $code=self::token($code,80);
        $table=$wpdb->prefix.self::TABLE_SUFFIX;
        // The schema is installed by install(); no DDL occurs in request handlers.
        $wpdb->insert($table,[
            'incident_id'=>substr(self::incident(),0,40),
            'correlation_id'=>substr(self::correlation(),0,32),
            'level'=>$level,'component'=>$component,'event'=>$event,'error_code'=>$code,
            'location'=>self::location(), 'actor_id'=>self::actor(),
            'duration_ms'=>max(0,min(3600000,$durationMs)), 'created_at'=>gmdate('Y-m-d H:i:s')
        ],['%s','%s','%s','%s','%s','%s','%s','%s','%d','%s']);
    }

    private static function token(string $value,int $max): string {
        $value=strtolower(trim($value));
        if ($value==='') return '';
        return preg_match('/^[a-z0-9_.:-]{1,'.$max.'}$/D',$value)?$value:'invalid';
    }
    private static function location(): string {
        $trace=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,8);
        $root=defined('WPAI_CLOUD_DIR')?rtrim(str_replace(chr(92),'/',WPAI_CLOUD_DIR),'/').'/':'';
        foreach($trace as $frame) {
            $file=$frame['file']??'';
            if (!is_string($file) || $file==='' || $root==='') continue;
            $normalized=str_replace(chr(92),'/',$file);
            if (strpos($normalized,$root)!==0 || basename($normalized)==='Diagnostics.php') continue;
            return basename($normalized).':'.max(0,(int)($frame['line']??0));
        }
        // Never attribute an application event to WordPress bootstrap files.
        return 'cloud-core';
    }
    private static function actor(): string {
        return function_exists('get_current_user_id')?(string)max(0,(int)get_current_user_id()):'0';
    }

    public static function install(): void {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        $table=$wpdb->prefix.self::TABLE_SUFFIX;
        $charset=$wpdb->get_charset_collate();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $sql="CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            incident_id varchar(40) NOT NULL,
            correlation_id char(32) NOT NULL,
            level varchar(12) NOT NULL,
            component varchar(40) NOT NULL,
            event varchar(64) NOT NULL,
            error_code varchar(80) NOT NULL DEFAULT '',
            location varchar(160) NOT NULL DEFAULT '',
            actor_id varchar(20) NOT NULL DEFAULT '0',
            duration_ms int unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY incident_id (incident_id),
            KEY correlation_id (correlation_id),
            KEY level_created (level,created_at),
            KEY created_at (created_at)
        ) {$charset};";
        dbDelta($sql);
        update_option('wpai_cloud_diagnostics_schema','1',false);
    }

    public static function ensureSchedule(): void {
        if (!wp_next_scheduled('wpai_cloud_diagnostics_cleanup')) {
            wp_schedule_event(time()+3600,'daily','wpai_cloud_diagnostics_cleanup');
        }
    }

    public static function cleanup(): void {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        $table=$wpdb->prefix.self::TABLE_SUFFIX;
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE created_at < %s",gmdate('Y-m-d H:i:s',time()-self::RETENTION_DAYS*DAY_IN_SECONDS)));
        $wpdb->query("DELETE FROM {$table} WHERE id NOT IN (SELECT id FROM (SELECT id FROM {$table} ORDER BY id DESC LIMIT ".self::MAX_ROWS.") retained)");
    }

    public static function shutdown(): void {
        $last=error_get_last();
        if (!is_array($last) || !in_array((int)($last['type']??0),[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)) return;
        // Record only a normalized PHP error type and source basename/line.
        self::record('critical','php','fatal_error','php_fatal_'.(int)$last['type'],0);
        error_log('[WP AI Admin Cloud] time_moscow='.Time::format(time()).' fatal_error incident='.self::incident().' type='.(int)$last['type'].' location='.basename((string)($last['file']??'')).':'.(int)($last['line']??0));
    }

    public static function menu(): void {
        add_submenu_page('tools.php','WP AI Admin — Диагностика','WP AI Admin Диагностика','manage_options','wpai-cloud-diagnostics',[self::class,'page']);
    }

    public static function page(): void {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Недостаточно прав.'));
        global $wpdb;
        $table=$wpdb->prefix.self::TABLE_SUFFIX;
        $incident=isset($_GET['incident'])&&is_string($_GET['incident'])?sanitize_text_field(wp_unslash($_GET['incident'])):'';
        $level=isset($_GET['level'])&&is_string($_GET['level'])?sanitize_key(wp_unslash($_GET['level'])):'';
        $where='WHERE 1=1'; $params=[];
        if ($incident!=='') { $where.=' AND incident_id=%s'; $params[]=$incident; }
        if (in_array($level,['warning','error','critical'],true)) { $where.=' AND level=%s'; $params[]=$level; }
        $sql="SELECT id,incident_id,correlation_id,level,component,event,error_code,location,actor_id,duration_ms,created_at FROM {$table} {$where} ORDER BY id DESC LIMIT 200";
        $rows=$params?$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A):$wpdb->get_results($sql,ARRAY_A);
        echo '<div class="wrap"><h1>WP AI Admin — Диагностика Cloud Core</h1>';
        echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=wpai-cloud')).'">Открыть центр диагностики подключений, лицензий и квот</a></p>';
        echo '<p>Журнал хранит только технические метаданные. Содержимое запросов, токены, пароли, ключи и тексты исключений не записываются.</p>';
        echo '<form method="get"><input type="hidden" name="page" value="wpai-cloud-diagnostics"><label>Incident ID <input name="incident" value="'.esc_attr($incident).'" class="regular-text"></label> <label>Уровень <select name="level"><option value="">Все</option>';
        foreach(['warning','error','critical'] as $v) echo '<option value="'.esc_attr($v).'" '.selected($level,$v,false).'>'.esc_html($v).'</option>';
        echo '</select></label> <button class="button">Фильтровать</button> <a class="button" href="'.esc_url(admin_url('tools.php?page=wpai-cloud-diagnostics')).'">Сбросить</a></form>';
        echo '<p>Последние 200 событий · хранение до '.self::RETENTION_DAYS.' дней · максимум '.number_format_i18n(self::MAX_ROWS).' записей.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Время МСК</th><th>Уровень</th><th>Событие</th><th>Компонент</th><th>Код</th><th>Incident</th><th>Correlation</th><th>Место</th><th>Пользователь</th><th>мс</th></tr></thead><tbody>';
        foreach((array)$rows as $row) {
            echo '<tr><td>'.esc_html(Time::format((string)$row['created_at'])).'</td><td>'.esc_html((string)$row['level']).'</td><td>'.esc_html((string)$row['event']).'</td><td>'.esc_html((string)$row['component']).'</td><td><code>'.esc_html((string)$row['error_code']).'</code></td><td><code>'.esc_html((string)$row['incident_id']).'</code></td><td><code>'.esc_html((string)$row['correlation_id']).'</code></td><td>'.esc_html((string)$row['location']).'</td><td>'.esc_html((string)$row['actor_id']).'</td><td>'.(int)$row['duration_ms'].'</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="10">Событий пока нет.</td></tr>';
        echo '</tbody></table></div>';
    }
}
