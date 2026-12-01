# Tariff catalogue and historical-record policy

**Current active catalogue:** `tariffs-v5-20261123`  
**Canonical runtime source:** `wp-ai-admin-cloud/config/plans.json`  
**Active scheme:** `tariffs_v3`

## One active catalogue

Only these five plan slugs may be offered, selected for a new purchase, or issued on a newly created licence:

| Stable slug | Display name | Actions per UTC day | Monthly RUB | Annual RUB | Sites |
|---|---|---:|---:|---:|---:|
| `free` | Free | 50 | 0 | — | 1 |
| `daily` | Daily | 500 | 899 | 9,999 | 1 |
| `pro` | Pro | 2,000 | 1,499 | 16,999 | 1 |
| `business` | PRO+ | 5,000 | 3,999 | 46,999 | 5 |
| `businesspro` | PRO++ | 10,000 | 8,999 | 105,999 | 50 |

The only active scheme is `tariffs_v3`. All five quotas use `calendar_day_utc`. The Cloud Gateway owns plan, licence, quota and balance decisions. Native and MCP display verified Cloud entitlements; neither may invent a paid plan from local options.

## Retire stale active configuration

The following are not current plan slugs or aliases and must never appear in active plan selectors, public API catalogues, checkout products, new licence issuance, or current pricing documentation:

- `power`, `agency`, `scale`
- historical Free=100 / monthly quota definitions
- `tariffs_v2` and obsolete tariff catalogue defaults

Do not translate old aliases by guesswork: their historical meanings are ambiguous. A new purchase must resolve to one of the five exact slugs above or fail closed. The build/CI contract test `tests/current-tariff-catalogue.php` checks the active Cloud catalogue against this policy.

## Preserve history without making it active

Historical financial records, Robokassa payment/callback records, receipts, quota ledger events, audit evidence, issued licence records, activation history and original entitlement terms are retained for accounting, refunds, disputes, support and traceability. They are not rewritten or deleted as part of catalogue cleanup.

Existing account records may still carry the pre-cutover `tariffs_v2` or `legacy_monthly_v1` scheme. These are migration inputs only: Cloud `QuotaPolicy` resolves an already-existing stable plan slug to the current approved `tariffs_v3` daily terms. The old schemes are not offered by the active catalogue, cannot be selected at checkout, are not defaults, and cannot be used to issue a new licence. New purchases and new licences always use `tariffs_v3` and the current five-tier catalogue. This preserves the account/ledger history while preventing an old scheme from selecting a new commercial plan.

No historical customer is silently repriced, downgraded, upgraded, or migrated by a code cleanup. Any entitlement migration must be a separate, owner-approved, audited operation with before/after evidence and a rollback plan. Historical ledger rows are never deleted to make quota tests pass.

## Release gate

Before merge or deployment, verify that:

1. `plans.json` has exactly the five active slugs and one active scheme.
2. Current API discovery, checkout, product mapping, licence issuance, Native UI and MCP expose only the current catalogue.
3. Legacy history is preserved and cannot influence new plan selection.
4. Native, Cloud Core and Secret History Scan pass on the same exact candidate SHA.
5. The production deployment is separately approved; passing CI does not migrate production accounts or data.
