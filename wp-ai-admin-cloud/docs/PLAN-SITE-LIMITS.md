# Server-side paired-site limits

The Cloud Core keeps three independent commercial limits. They must not be conflated:

| Policy | Meaning | Authority |
|---|---|---|
| `daily_limit` | Successful billable tool actions per Moscow calendar day | Cloud quota policy and ledger |
| `site_limit` | Maximum active paired WordPress sites for one account | Cloud `config/plans.json` |
| `activation_limit` | Maximum active site activations for one specific licence key | Cloud licence registry; paid product issuance sets it from that offer's site allowance |

## Canonical paired-site allowances

The server-owned `site_limits` map in `config/plans.json` is authoritative:

| Plan | Active paired sites |
|---|---:|
| Free | 1 |
| Daily | 1 |
| Pro | 1 |
| PRO+ | 5 |
| PRO++ | 50 |

Native requests and WordPress options cannot submit or override this value. Cloud resolves the account's effective plan from the active server-side entitlement and normalizes retired plan aliases before reading the allowance. The paid checkout offer's `sites` metadata also sets the issued key's independent `activation_limit`; for current offers the numbers match, but the two checks are not interchangeable. Manually issued keys keep their own activation limit (default 1) unless the issuer explicitly sets another value.

## Admission and downgrade behavior

- New pairing and reactivation of a revoked/disconnected registration are admitted only when the current active-site count is below the effective `site_limit`.
- Activating a purchased licence on a paired site is a second, per-key check against `activation_limit`. A PRO+ key may therefore activate on up to five sites, but the account cannot pair more than five active sites even if a key has spare activation slots.
- The count and insert/update run in the same transaction after locking the account row. SQLite uses its write transaction; MySQL uses the account-row lock to serialize concurrent admissions.
- Reconnecting an already-active registration is idempotent and remains allowed even if the account is over-limit after a downgrade.
- Disconnecting/revoking a site frees one active slot. Historical registration and audit rows are retained.
- Upgrades apply immediately to subsequent admissions.
- Downgrades never silently disconnect or delete existing sites. The account is reported as over-limit; new connections/reactivations remain blocked until the active count is below the new allowance.
- Expired/revoked/suspended paid licences resolve to the server FREE entitlement before admission. Disabled accounts and explicit service-access revocation remain fail-closed.

## Signed Native projection

The Cloud site-usage signature includes:

- `site_limit`: effective server allowance;
- `active_sites`: current active paired-site count;
- `sites_over_limit`: whether active count exceeds the allowance.

Native validates the three fields as a complete, strictly typed set and checks that the over-limit flag matches the signed counts. The fields are optional only for backward compatibility with older Cloud versions; absent fields are exposed as unknown, never inferred locally.

These projection fields are read-only display evidence. They do not create entitlements, grant access, or authorize a site connection. Licence activation counts remain a separate signed licence detail.

## Release qualification

The dedicated `tests/plan-site-limits.php` suite runs against SQLite and MySQL. It covers all five plans, boundary conditions, active reconnect, disconnect, upgrade, downgrade, expiry/revocation fallback, disabled accounts, and concurrent independent connection processes. Native's `tests/cloud-usage-projection.php` covers signed field validation and compatibility with older Gateway responses.
