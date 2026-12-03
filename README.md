# WP AI Admin — основной репозиторий разработки

**Актуальность: 3 декабря 2026.** darcreid163/okean-ai-admin — основной публичный монорепозиторий Native + Cloud Core. Все ветки, коммиты, PR, CI-логи и артефакты публичны. Не добавлять сюда секреты, ключи, персональные данные, production-бэкапы, дампы БД или конфигурации с учётными данными.

## Текущая рабочая конфигурация и кандидат

- Production wpaiadmin.ru (только read-only сверка): Native **2.1.18**, Cloud Core **0.3.13-dev**, WordPress 7.1.5, PHP 8.5.13, WooCommerce 11.3.1, Elementor 4.4.2, Woodmart Child 1.0.0.
- Подтверждённая серверная entitlement-проекция: **PRO++ / businesspro**, 10 000 действий за календарный день UTC, схема tariffs_v3, политика tariffs-v3. На сайте Gateway включён, Cloud DB schema 4. Никакие production-миграции в ходе аудита не запускались.
- Интеграционный кандидат: [PR #282](https://github.com/darcreid163/okean-ai-admin/pull/282), ветка integration/cloud-free-native-diagnostics-20261203, Native **2.1.19**, DB schema 25, Cloud Core **0.3.13-dev**, Gateway schema 4.
- PR #282 — Draft, не слит в main и не развернут. Exact HEAD `4bf8c00cb523ddd04d10789e7527e9a428f8ab4f`: Native, Cloud Core и Secret History Scan PASS; Native ZIP build/provenance/install matrix PASS. Оставить Draft до ручной staging/live acceptance.
- Последний интеграционный набор включает Cloud FREE provisioning, safe diagnostics, admin-only operator bootstrap, Native Cloud-only entitlement/quota authority, REST/MCP/Agent ограничения, WooCommerce rollback freshness и тесты совместимости миграции с действующим tariffs_v3 PRO++.
- Точные SHA-256 PHP-файлов, установленных на production, не подтверждены: доступный удалённый интерфейс не разрешает читать исходники каталогов плагинов. Runtime diagnostics подтверждают поведение и версии, но не доказывают побайтовое совпадение исходников.

**Не выполнять** merge, tag/release, production deployment, включение платёжного приёма или изменение production-данных без отдельного подтверждения и завершения всех релизных ворот.

## Коммерческая модель

Канонический источник тарифов и квот — Cloud Core: wp-ai-admin-cloud/config/plans.json, каталог tariffs-v5-20261123, единственная активная схема tariffs_v3. Все квоты календарные, по UTC.

| План | Действия в сутки | В месяц | В год | Сайты |
|---|---:|---:|---:|---:|
| Free | 50 | 0 ₽ | — | 1 |
| Daily | 500 | 899 ₽ | 9 999 ₽ | 1 |
| Pro | 2 000 | 1 499 ₽ | 16 999 ₽ | 1 |
| PRO+ | 5 000 | 3 999 ₽ | 46 999 ₽ | 5 |
| PRO++ | 10 000 | 8 999 ₽ | 105 999 ₽ | 50 |

Все пять тарифов предоставляют одинаковый набор функций; квота ограничивает число тарифицируемых действий, а не скрывает инструменты. Native не содержит собственного каталога тарифов, Local Owner entitlement или локального источника квоты. Только свежая подписанная проекция Cloud может подтвердить тариф и остаток. Без pairing или при неизвестной/устаревшей проекции тариф остаётся unknown, а платные действия блокируются. Новый пользователь получает серверный FREE 50/day автоматически; beta-допуск не требуется. Платные тарифы выдаются только после подтверждённой оплаты или ручной выдачи лицензии администратором Cloud.

Автоматическое списание денег и автопродление отключены. Исторические платежи, лицензии, квотные события и audit evidence сохраняются; удаление старых схем не должно переписывать финансовую историю. Подробности: [политика каталога тарифов](docs/TARIFF-CATALOGUE-POLICY.md).

## Архитектура и границы

- okean-ai-admin — единственный активный development monorepo Native + Cloud.
- wp-ai-admin-cloud/ — Cloud Core и Gateway.
- darcreid163/wp-ai-admin и darcreid163/wp-ai-admin-cloud-core — исторические split snapshots, не источники текущей разработки.
- WP-AI-ADMIN-TEST — только синтетические тестовые артефакты.

Не копировать исторические split snapshots поверх монорепозитория и не удалять историю веток массово.

## Безопасный цикл операций

READ → PLAN → SANDBOX → DIFF → APPROVAL → APPLY → VERIFY → RECEIPT/PROOF → ROLLBACK.

Прямые неограниченные live-записи отключены. Для изменений требуется подтверждение человека в wp-admin; Cloud Gateway является центральной точкой авторизации и учёта. Внешние REST/Application Password клиенты и Native Agent не должны обходить центральную тарификацию. AI Lifecycle Control и Test Automation — отдельные opt-in механизмы; после смены build администратор должен проверить их состояние.

## Состояние интеграции

- PR #253 и PR #268 — слиты в main; их платежная/лицензионная и FREE provisioning основы сохранены.
- PR #282 консолидирует принятые изменения #279, #267, #271 и #281, Cloud-only Native authority из #269 и rollback cache freshness из #280.
- PR #269 и #280 закрыты как superseded после проверки переноса и зелёного exact-head CI. Автоматический отзыв доступа при demotion роли из #280 не принят: финальная политика сохраняет FREE для всех зарегистрированных пользователей независимо от роли; явный `wpai_gateway_access_revoked` остаётся.
- PR #266 (i18n) остаётся отдельной необязательной задачей и не входит в текущий release freeze.
- Исторические PR #270, #271, #279 и #281 закрыты без merge; их принятые изменения интегрированы или заменены в #282. Не возобновлять старые ветки без конкретного отсутствующего изменения.

## Что блокирует Beta-релиз

1. <badge>Закрыто</badge> Exact-head CI Native + Cloud Core + Secret History Scan на финальном SHA `4bf8c00cb523ddd04d10789e7527e9a428f8ab4f` — PASS.
2. Установка точного Native ZIP и Cloud Core кандидата на отдельную disposable/staging WordPress, затем upgrade/restore acceptance.
3. Live acceptance на wpaiadmin.ru только после отдельного разрешения: FREE для нового пользователя, сохранение действующего PRO++, OAuth/pairing, sandbox → approval → apply → verify → rollback.
4. Реальный Robokassa Test Mode: checkout → callback → Cloud licence → email → одноразовый показ ключа → Native activation → partial/full refund и повторные callbacks.
5. Реальная ChatGPT OAuth expiry/reconnect/revoke квалификация; refresh tokens и offline_access запрещены.
6. Независимый security review и проверка multi-tenant isolation.
7. Финальные Terms, Privacy, refund/support, subprocessor и retention сведения с одобрением владельца/юриста.
8. Проверка точного ZIP, WordPress.org metadata/readme validator и ручная QA-инструкция.

## CI и разработка

- [Native validation](.github/workflows/native-validate.yml)
- [Cloud Core validation](.github/workflows/cloud-validate.yml)
- [Secret history scan](.github/workflows/secret-history-scan.yml)

Артефакты CI — кандидаты для проверки, не production deployment. Native ZIP и Cloud Core собраны отдельно, provenance/SHA-256 проверены; Native ZIP установлен на три WordPress/PHP профиля. Native ZIP SHA-256: `847aad55ff972b180374423b55636f6e5fcb418edf3078f3b07697764655d14d`. [Native artifact](https://github.com/darcreid163/okean-ai-admin/actions/runs/47054763248/artifacts/15694127427) · [Cloud artifact](https://github.com/darcreid163/okean-ai-admin/actions/runs/47054763157/artifacts/15694587733).

## Документация

Начальная точка — [индекс документации](docs/README.md). Датированные аудиты и миграционные записи сохраняются для трассируемости; текущий статус определяют PR #282, последний exact-head CI и актуальный [Release Audit](docs/RELEASE-AUDIT-2026-12-03.md).
