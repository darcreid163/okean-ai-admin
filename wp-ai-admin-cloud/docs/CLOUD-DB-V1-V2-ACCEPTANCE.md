# WordPress Cloud DB schema v1 → v2 acceptance

## Historical source identity

The requested historical 0.3.6 and recovered 0.3.11 entrypoints both declare `WPAI_CLOUD_DB_VERSION=1` and call `WPAI_Cloud_DB::install()/maybe_upgrade()`.

The private repository comparison on 2026-12-04 confirmed the exact same historical migration source in both refs:

| Historical ref | Entrypoint version | Entrypoint blob | `class-wpai-cloud-db.php` blob |
|---|---|---|---|
| `wp-ai-admin-cloud-core:main` | 0.3.6 | `1cef7f236d391eba41f125aed080f1c2856f7a75` | `5225784c9b4ad6e821ee4fcb728edfcf226ffc8a` |
| `wp-ai-admin-cloud-core:recovery/cloud-0.3.11-artifact-20261021` | 0.3.11 | `d0c02582b9fe4ea63600168add78190f6fafec2b` | `5225784c9b4ad6e821ee4fcb728edfcf226ffc8a` |

The database migration class is byte-identical across the two historical starting points. The active development candidate remains the monorepo's 0.3.13-dev source; do not copy private Cloud source into the historical private repository or treat this test as production authorization.

## Schema delta

Candidate `wp-ai-admin-cloud/includes/class-wpai-cloud-db.php` extends `wpai_plan_versions` additively with:

- `scheme varchar(64) NOT NULL DEFAULT 'legacy_monthly_v1'`
- `quota_status varchar(32) NOT NULL DEFAULT 'approved'`
- index `scheme`
- index `quota_status`

No existing table or column is dropped by this migration. `dbDelta()` remains the WordPress schema migration mechanism. Candidate entrypoint sets `WPAI_CLOUD_DB_VERSION=2`.

## Automated acceptance added

The disposable WordPress/MySQL restore fixture now asserts:

1. Historical seed state reports Cloud DB schema version 1 and does not have the two new columns/indexes.
2. Candidate upgrade reports schema version 2 and both columns/indexes.
3. Legacy plan and plan-version rows retain their original IDs and original column values.
4. Existing legacy version rows receive only the declared safe defaults for the two new columns.
5. The tariff-v3 catalogue contains exactly five rows with the canonical 50/500/2,000/5,000/10,000 quotas and approved quota status.
6. Re-running `WPAI_Cloud_DB::install()` (dbDelta + seeding) leaves the plan tables and timestamps unchanged.
7. `/wpai-cloud/v1/status` reports version 0.3.13-dev and DB version 2.
8. `/wpai-cloud/v1/plans` retains the response envelope and exposes top-level items, target.items, UTC periods, payment-disabled flags, and the 1/1/1/5/50 site offers.

The existing smoke runner uses the recovered 0.3.11 runtime as its executable historical baseline. Because the exact 0.3.6 and 0.3.11 DB migration class is identical, the same DB schema fixture qualifies the SQL migration implementation. It does not by itself prove every unrelated 0.3.6 Gateway runtime behavior.

## Boundaries

- Disposable WordPress and MySQL only.
- Robokassa payment execution remains disabled.
- No production database, account, licence, payment or server is touched.
- Native 2.1.18/2.1.19 external-client acceptance remains a separate compatibility gate until verified against their exact released client sources.
