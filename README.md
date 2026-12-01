# WP AI Admin — основной репозиторий разработки

**Актуальность: 30 ноября 2026.** Этот репозиторий `darcreid163/okean-ai-admin` — основной монорепозиторий Native + Cloud Core. Репозиторий сейчас **PUBLIC**: считайте все ветки, коммиты, PR, логи CI и артефакты публично раскрытыми. Не добавляйте сюда секреты, ключи, персональные данные, production-бэкапы, дампы БД или конфигурацию с учетными данными.

## Текущий кандидат

- Основной интеграционный PR: [#253](https://github.com/darcreid163/okean-ai-admin/pull/253).
- Ветка: `codex/robokassa-paid-entitlements-reconciled`.
- Состояние PR: OPEN, Draft, не влит в `main`.
- Native: **2.1.18**, DB schema 25.
- Cloud Core: **0.3.13-dev**, Gateway schema 4.
- Последний executable/test candidate до исправления точного MCP replay: `5d47ca696b07b65e5bdfc26a8fc6b52cbe774e45`; последующие обновления этого статуса в Release Audit — документационные.
- Ветка содержит тесты, проверяющие daily signed activation fixture, отдельные JSON-RPC IDs для разных payload, точный replay одинакового запроса и единый активный каталог тарифов v5.
- Последний полностью квалифицированный executable baseline: `1681bedf19194a01936a806350306b1b1464ea1b` — Native, Cloud Core и Secret History Scan прошли на одном SHA.
- Exact-head Native, Cloud Core и Secret History Scan для `c75f8bfe3a40ea5fa30da459c03b4700f6a6946a` запущены: Native run `46583107445`, Cloud Core run `46583107463`, Secret History Scan run `46583107453`. До завершения всех трёх и проверки логов кандидат не квалифицирован.
- Ветка синхронизирована с `main` по истории: merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791` включает `main` (`a06c68e52ad17f52bb16902e2f75211500a30163`) вторым родителем. GitHub compare подтверждает 0 commits behind и `mergeable:true`. PR #253 остаётся Draft/open и не влит в `main`.

**Не выполнять** force-push, merge PR #253 в `main`, tag, публикацию, production deployment, включение платных платежей или изменение production-данных без отдельного подтверждения и прохождения релизных ворот.

Актуальный статус, подтвержденные тесты, ограничения и блокеры: [Consolidated Beta Release Audit](docs/RELEASE-AUDIT-2026-11-30.md). Текущий release tracker: [Issue #40](https://github.com/darcreid163/okean-ai-admin/issues/40). Навигация по документации: [docs/README.md](docs/README.md). Ветка также содержит [руководство пользователя на русском](docs/USER-DOCUMENTATION-DRAFT-RU.md), [карту данных и черновик Privacy](docs/PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md) и [юридический чек-лист](docs/LEGAL-COMPLIANCE-CHECKLIST.md); это внутренние черновики, не готовые к публикации.

## Коммерческая модель

Утвержденный каталог тарифов; квоты сбрасываются по календарному дню UTC:

| План | Действия в день | В месяц | В год | Сайты |
|---|---:|---:|---:|---:|
| Free | 50 | 0 ₽ | — | 1 |
| Daily | 500 | 899 ₽ | 9 999 ₽ | 1 |
| Pro | 2 000 | 1 499 ₽ | 16 999 ₽ | 1 |
| PRO+ | 5 000 | 3 999 ₽ | 46 999 ₽ | 5 |
| PRO++ | 10 000 | 8 999 ₽ | 105 999 ₽ | 50 |

Все функции Native Free доступны на бесплатном плане; квота ограничивает число тарифицируемых действий, а не скрывает функциональность. Автономный Local Owner без Cloud pairing использует локальный Free 50/day. После действительного Cloud pairing тариф и расход определяет Cloud; Native не подменяет недоступные подписанные данные локальным балансом. Сервисные операции с нулевой стоимостью не списывают действия. Автоматическое списание денег и автопродление отключены.

Источник тарифной политики в кандидате: `wp-ai-admin-cloud/config/plans.json` (v5, единственная схема `tariffs_v3`). В текущем `main` пока остается v4/`tariffs_v2` и старый `legacy_plans`; это устаревшая база до слияния кандидата, не использовать ее как актуальный коммерческий каталог. Кандидат заменяет активную конфигурацию на пять тарифов v5. См. [политику каталога тарифов](docs/TARIFF-CATALOGUE-POLICY.md). Устаревшие активные тарифы и алиасы не участвуют в новых продажах и выдаче лицензий. Исторические платежи, квотные события и выданные лицензии сохраняются; прежние entitlement-схемы допустимы только для уже существующих записей и не являются источником новых продаж. Правила: [политика каталога тарифов](docs/TARIFF-CATALOGUE-POLICY.md). CI проверяет единственный активный каталог и точное соответствие цен, квот и товаров.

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
