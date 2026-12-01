# WP AI Admin translations

WP AI Admin uses the standard WordPress gettext/i18n system.

## Language policy

- The administration interface follows the locale selected by WordPress for the current user/request. In wp-admin this normally respects the administrator's profile language.
- The initial supported language set is Russian (`ru_RU`), English (`en_US`) and Kazakh (`kk`; `kk_KZ` is normalized to the WordPress locale `kk`).
- The locale registry reserves future language packs for Belarusian (`be_BY`), Uzbek (`uz_UZ`), Kyrgyz (`ky`), Tajik (`tg`), Turkmen (`tk`), Azerbaijani (`az`), Armenian (`hy`) and Romanian/Moldovan (`ro_MD`). These are planned locales, not completed translations.
- WordPress language packs and standard gettext catalogues remain supported. No global WordPress language setting is changed by this plugin.

## Catalogue naming

Use the text domain `okean-ai-admin` and the standard filenames:

- `okean-ai-admin-ru_RU.po` / `.mo`
- `okean-ai-admin-en_US.po` / `.mo`
- `okean-ai-admin-kk.po` / `.mo`

Keep source strings in English where practical. Wrap user-visible PHP strings with WordPress translation functions such as `__()`, `_e()`, `esc_html__()`, `esc_attr__()` and `_x()`. Add translator comments for placeholders and context. Generated `.mo` files must be built and tested as part of the installable ZIP process before a language is advertised as fully translated.

## API and MCP compatibility boundary

Never translate machine-facing identifiers or protocol contracts:

- MCP tool names, argument names, JSON schema keys and resource URIs;
- REST routes, request/response field names, error codes and stable enum values;
- tariff slugs (`free`, `daily`, `pro`, `business`, `businesspro`), quota period keys and licence identifiers;
- audit event types, operation types and database values.

Only human-readable labels, descriptions, dashboard notices and documentation are localized. This keeps OpenCode, ChatGPT and other MCP clients interoperable regardless of the administrator's language.

## Adding a language

1. Add its canonical WordPress locale to `OAI_I18n::future_locales()` (or move it to `active_locales()` once translated and reviewed).
2. Generate/update the POT template and create the matching PO catalogue.
3. Compile the MO catalogue in the release build and include it in the Native ZIP.
4. Run locale, placeholder, escaping and UI smoke tests in that language.
5. Mark the locale active only after a human translation review. Do not rely on machine translation for security, payment, licence or destructive-operation wording.
