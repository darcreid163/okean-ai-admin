# WP AI Admin — основной репозиторий разработки

**Актуальность: 1 декабря 2026.** Этот репозиторий `darcreid163/okean-ai-admin` — основной монорепозиторий Native + Cloud Core. Репозиторий сейчас **PUBLIC**: считайте все ветки, коммиты, PR, логи CI и артефакты публично раскрытыми. Не добавляйте сюда секреты, ключи, персональные данные, production-бэкапы, дампы БД или конфигурацию с учетными данными.

## Текущий кандидат

- Основной монорепозиторий: `darcreid163/okean-ai-admin`; рабочая ветка по умолчанию — `main`.
- Последний подтвержденный merge в main: PR #268, merge commit `5b2f0508c5eb68846009e17d5d18455a5aa10097`.
- PR #253 — merged; он объединил Native/Cloud тарифы и Robokassa entitlement reconciliation.
- PR #268 — merged; Cloud Core создаёт серверный бессрочный FREE entitlement при первичном provision аккаунта до проверки eligibility. Само назначение FREE не повышает роль и не отменяет существующее правило доступа: обычный subscriber без beta-допуска/платной лицензии не получает Gateway pairing только из-за FREE.
- Native: **2.1.19 candidate**, DB schema 25. PR #269: Cloud — единственный источник тарифов/квот; локальные тарифы, Local Owner entitlement и локальное списание отключаются.
- PR #269: [Cloud — единственный источник тарифов/квот](https://github.com/darcreid163/okean-ai-admin/pull/269). Native 2.1.19 candidate проходит повторную exact-head CI проверку; до завершения всех PHP, WordPress smoke, Cloud Core и Secret History Scan PR не квалифицирован и не влит.
- Cloud Core: **0.3.13-dev**, Gateway schema 4; исходный код Free provisioning уже в main, но фактическая установка этого кандидата на `wpaiadmin.ru` отдельно не подтверждена.
- Native показывает тариф и квоту только из свежей подписанной Cloud projection. Без pairing или при stale/unknown projection тариф и остаток не подменяются локальным Free.
- Прямые Native MCP/OAuth/Agent подключения ограничены read-only поверхностью; billable MCP/Agent writes должны идти через Cloud Gateway. wp-admin human approval flow сохраняется.
- При обновлении Native build 2.1.19 AI Lifecycle Control и Test Automation sessions сбрасываются в disabled как мера безопасности; администратор должен проверить и при необходимости включить их повторно.

**Не выполнять** production deployment, выпуск публичного релиза/tag, включение платных платежей или изменение production-данных до завершения exact-head CI, установки кандидатов и live acceptance.

Актуальные релизные блокеры: Robokassa Test Mode checkout → callback → email → одноразовый показ ключа → Native activation → refund/concurrency E2E; ChatGPT OAuth expiry/reconnect; независимый security review; финальные Terms/Privacy/refund/support/subprocessor/retention данные; WordPress.org official readme validator и проверка точного Native ZIP. Документы и юридические черновики перечислены в [docs/README.md](docs/README.md).

## Коммерческая модель

Утвержденный каталог тарифов; квоты сбрасываются по календарному дню UTC:

| План | Действия в день | В месяц | В год | Сайты |
|---|---:|---:|---:|---:|
| Free | 50 | 0 ₽ | — | 1 |
| Daily | 500 | 899 ₽ | 9 999 ₽ | 1 |
| Pro | 2 000 | 1 499 ₽ | 16 999 ₽ | 1 |
| PRO+ | 5 000 | 3 999 ₽ | 46 999 ₽ | 5 |
| PRO++ | 10 000 | 8 999 ₽ | 105 999 ₽ | 50 |

Все пять планов предоставляют одинаковый набор функций; квота ограничивает число тарифицируемых действий, а не скрывает инструменты. Таблица выше — справочная информация о тарифах, а не локальная логика Native. Канонический runtime-источник — Cloud `wp-ai-admin-cloud/config/plans.json` (`tariffs-v5-20261123`, единственная активная схема `tariffs_v3`). Native не содержит собственного каталога тарифов и не назначает локальный Free: без свежей подписанной проекции Cloud тариф и квота имеют состояние `unknown`, а платные MCP/Agent-действия блокируются. Сервисные операции, классифицированные сервером как нетарифицируемые, не списывают действия. Автоматическое списание денег и автопродление отключены.

См. [политику каталога тарифов](docs/TARIFF-CATALOGUE-POLICY.md). Устаревшие активные тарифы и алиасы не участвуют в новых продажах и выдаче лицензий. Исторические платежи, квотные события и выданные лицензии сохраняются; прежние entitlement-схемы допустимы только для уже существующих записей и не являются источником новых продаж. Правила: [политика каталога тарифов](docs/TARIFF-CATALOGUE-POLICY.md). CI проверяет единственный активный каталог и точное соответствие цен, квот и товаров.

## Архитектура и границы репозиториев

- `okean-ai-admin` — единственный активный development monorepo для Native + Cloud Core.
- `wp-ai-admin-cloud/` — Cloud Core и Gateway в составе монорепозитория.
- `darcreid163/wp-ai-admin` — исторический публичный Native snapshot, не источник текущей разработки.
- `darcreid163/wp-ai-admin-cloud-core` — исторический Cloud snapshot, не источник текущей разработки.
- `WP-AI-ADMIN-TEST` — только синтетические тестовые артефакты.

Не копировать старые split-repository snapshots поверх монорепозитория и не удалять исторические ветки массово.

## Безопасный цикл операций

`READ → PLAN → SANDBOX → DIFF → APPROVAL → APPLY → VERIFY → RECEIPT/PROOF → ROLLBACK`.

Прямые live-записи отключены. По умолчанию требуется ручное подтверждение. Test Automation — ограниченный режим для disposable/staging сессии, не разрешение на операции с production-данными. Проверки выполняются на тестовых WordPress, SQLite/MySQL и HPOS окружениях.

## Что еще блокирует Beta

1. Exact-head Native + Cloud Core + Secret History Scan для текущего PR HEAD `a3f813fc9011a96502591abeeab2e49e61f3c5ba` (Native 46418793500, Cloud 46418793521, Secret History Scan 46418793533 — queued/pending).
2. Сверка и устранение расхождения ветки PR #253 с `main` без force-push и потери документации.
3. Реальный Robokassa Test Mode checkout → callback → email → одноразовый показ ключа → Native activation → refund/concurrency E2E.
4. Реальный ChatGPT OAuth expiry/reconnect test.
5. Независимый security review.
6. Финальные Terms/Privacy/refund/support/subprocessor/retention данные и юридическое одобрение.
7. WordPress.org official readme validator и проверка точного Native ZIP перед отправкой.

Подробные критерии и доказательства находятся в Release Audit и Issue #40. Зеленый CI на старом SHA не закрывает более поздние изменения.

## CI и разработка

Основные workflow:
- [Native validation](.github/workflows/native-validate.yml)
- [Cloud Core validation](.github/workflows/cloud-validate.yml)

Ни один workflow не должен использовать production secrets. Артефакт Native должен содержать только Native plugin; Cloud Core собирается отдельно. Установка, upgrade и restore проверяются на точных собранных артефактах.

## Исторические документы

Старые аудиты, release snapshots, migration notes и отчеты CI сохраняются для трассируемости. Они не являются текущими инструкциями, если их статус/commit отличается от Release Audit от 30 ноября 2026.
