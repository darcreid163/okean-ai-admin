# Индекс документации WP AI Admin

**Актуальность: 3 декабря 2026.** Этот каталог содержит действующие политики, инструкции, юридические черновики и исторические доказательства. Датированные аудиты сохраняются для трассируемости; текущий статус определяют PR #282, его exact-head CI и новый Release Audit.

## Текущая интеграция и релизный статус

- [Release Audit — 3 декабря 2026](RELEASE-AUDIT-2026-12-03.md) — эталон сравнения рабочего wpaiadmin.ru, GitHub main, интеграционного PR #282, результатов CI, оставшихся блокеров и плана безопасного завершения.
- [PR #282](https://github.com/darcreid163/okean-ai-admin/pull/282) — единственный текущий интеграционный кандидат Native + Cloud Core. Draft, не слит и не развернут. Exact-head CI на qualified source/package SHA `471d744f46724ab3e955fde3f445ca6a579b19f9` зелёный; Native ZIP build/install и Cloud artifact PASS. Последующие изменения ветки — только документация.
- [Issue #40](https://github.com/darcreid163/okean-ai-admin/issues/40) — канонический GitHub release tracker; синхронизировать с актуальным Release Audit.
- [Issue #212](https://github.com/darcreid163/okean-ai-admin/issues/212) — freeze и обязательный acceptance contract.
- [Issue #203](https://github.com/darcreid163/okean-ai-admin/issues/203) — Robokassa checkout → Cloud licence → Native activation E2E.
- [Issue #92](https://github.com/darcreid163/okean-ai-admin/issues/92) — реальная ChatGPT OAuth expiry/reconnect/revoke квалификация.
- [Issue #261](https://github.com/darcreid163/okean-ai-admin/issues/261) — завершение Cloud-only Native tariff/quota authority и live paired-site acceptance.

### PR disposition

- **#253** — merged; базовая интеграция тарифов, Robokassa и выдачи лицензий.
- **#268** — merged; серверное FREE provisioning.
- **#282** — текущая консолидация: FREE policy, diagnostics, operator bootstrap, Native Cloud-only licence/quota authority, external REST read-only, Agent write restriction, signed Cloud dispatch, WooCommerce rollback freshness и compatibility tests.
- **#279, #267, #269, #270, #271, #280, #281** — закрыты без merge; принятые изменения интегрированы или намеренно заменены в #282. #270 и роль-based revoke из #280 исключены из-за конфликта с финальной политикой.
- **#269** — закрыт как superseded; Cloud-only Native hardening и тесты перенесены/сверены в #282.
- **#280** — закрыт как superseded; rollback freshness patch включён в #282, fixture QA заменён более строгой Native smoke/package-install матрицей. Автоматический отзыв по смене роли не принят из-за финальной политики FREE для всех зарегистрированных пользователей.
- **#266** — необязательная i18n работа, остаётся отдельной задачей и не входит в текущий release freeze.
- Не возобновлять старые ветки и не сливать PR в main без отдельного согласования.

## Канонические политики

- [Тарифный каталог и сохранение исторических записей](TARIFF-CATALOGUE-POLICY.md) — пять тарифов, одна схема tariffs_v3, квоты UTC, цены, продукты и миграционные ограничения.
- [Реестр лицензий](LICENSE-REGISTRY.md) — серверная выдача, привязки, активации, история и revoke.
- [Robokassa → WooCommerce → Cloud licence](ROBOKASSA-LICENSE-AUTOMATION.md) — требования к проверке оплаты и выпуску лицензии; реальный E2E ещё нужен.
- [Cloud Admin Diagnostics](CLOUD-ADMIN-DIAGNOSTICS.md) — безопасная диагностика панели Cloud без раскрытия исключений/секретов.
- [Data flow](DATA-FLOW.md) и [Data retention](DATA-RETENTION.md) — потоки и сроки хранения данных.
- [Operation risk policy](OPERATION-RISK-POLICY.md) — классификация операций, sandbox, approval и rollback.
- [Repository boundaries](REPOSITORY-BOUNDARIES.md) — единственный активный монорепозиторий и правила исторических snapshots.

## Архитектура и подключение

- [ChatGPT connection contract](CHATGPT-CONNECTION-CONTRACT.md) и [amendment 2026-11-18](CHATGPT-CONNECTION-CONTRACT-ADDENDUM-2026-11-18.md) — действующий контракт подключения; исторические refresh-token положения superseded.
- [ChatGPT token renewal qualification](CHATGPT-TOKEN-RENEWAL-QUALIFICATION.md) — подтверждение истечения и повторной авторизации.
- [Abilities Cloud 0.3.13 gate](ABILITIES-CLOUD-0313-GATE.md) — Cloud abilities contract.
- [Agent collaboration](AGENT-COLLABORATION.md) — правила работы нескольких агентов.
- [Creation claim audit](CREATION-CLAIM-AUDIT.md), [reconciliation](CREATION-CLAIM-RECONCILIATION.md), [identity](CREATION-INTENT-IDENTITY.md) и [evidence retention](CREATION-EVIDENCE-RETENTION.md) — создание, идемпотентность и доказательства.
- [Elementor page creation intents](ELEMENTOR-PAGE-CREATION-INTENTS.md), [Media](MEDIA-CREATION-INTENTS.md), [Menus](MENU-CREATION-INTENTS.md), [Menu items](MENU-ITEM-CREATION-INTENTS.md), [Products](PRODUCT-CREATION-INTENTS.md) и [Workspaces](WORKSPACE-CREATION-INTENTS.md) — отдельные lifecycle-контракты.
- [CI acceptance lab](CI-ACCEPTANCE-LAB.md) — изолированные WordPress/DB тесты; production не является тестовой лабораторией.

## Документация пользователя и публикация

- [Русское руководство пользователя](USER-DOCUMENTATION-DRAFT-RU.md)
- [Russian user guide](USER-GUIDE-RU-DRAFT.md)
- [English user guide](USER-GUIDE-EN-DRAFT.md)
- [WordPress.org publication plan](WORDPRESS-ORG-PUBLICATION-PLAN.md)
- [WordPress.org readme draft](WORDPRESS-ORG-README-DRAFT.txt)
- [Privacy/data disclosure draft](PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md)
- [Privacy Policy EN](PRIVACY-POLICY-DRAFT-EN.md) и [RU](PRIVACY-POLICY-DRAFT-RU.md)
- [Terms of Service EN](TERMS-OF-SERVICE-DRAFT-EN.md) и [RU](TERMS-OF-SERVICE-DRAFT-RU.md)
- [Legal compliance checklist](LEGAL-COMPLIANCE-CHECKLIST.md) и [legal/licensing review](LEGAL-AND-LICENSING-REVIEW.md)

**Важно:** руководства, Terms, Privacy и WordPress.org listing — внутренние черновики. Перед публикацией заполнить placeholders, проверить фактические data processors/retention/support/refund details и получить одобрение владельца/юриста.

## Исторические аудиты и snapshots

Следующие документы — датированные свидетельства, а не текущая инструкция: [Release Audit 2026-11-30](RELEASE-AUDIT-2026-11-30.md), [Release Integration Status 2026-11-25](RELEASE-INTEGRATION-STATUS-2026-11-25.md), [Repository Reconciliation 2026-11-24](REPOSITORY-RECONCILIATION-2026-11-24.md), [Beta Readiness 2026-11-16](BETA-READINESS-2026-11-16.md), [Beta Readiness 2026-11-14](BETA-READINESS-2026-11-14.md), [Audit 2026-10-22](AUDIT-2026-10-22.md). Их старые версии, тарифы, SHA, PR статусы и CI результаты не использовать как актуальные без повторной проверки.
