# Cloud Core connection, public MCP and Native execution contract

## Trust model

Cloud Core is the sole authority for accounts, site registrations, licenses, tariffs, quotas, usage ledger, OAuth clients and grants. Native WP AI Admin is the site-local executor and admin UI; it does not issue local OAuth credentials or grant paid entitlements. AI clients connect only to Cloud Core. The WordPress administrator proves site ownership during pairing and controls local AI Lifecycle Control.

## Canonical route map

### Cloud Core public routes

| Purpose | Route | Method |
|---|---|---|
| AI-client MCP | `https://wpaiadmin.ru/mcp` | POST JSON-RPC / Streamable HTTP |
| Health | `/wp-json/wpai-cloud/v1/health` | GET |
| Service status | `/wp-json/wpai-cloud/v1/status` | GET |
| Public tariff catalogue | `/wp-json/wpai-cloud/v1/plans` | GET |
| OAuth client registration | `/wp-json/wpai-cloud/v1/oauth/register` | POST JSON |
| OAuth token exchange and refresh | `/wp-json/wpai-cloud/v1/oauth/token` | POST form-urlencoded |
| OAuth revocation | `/wp-json/wpai-cloud/v1/oauth/revoke` | POST form-urlencoded |

OAuth discovery metadata belongs to the Cloud Core authorization surface. Clients must use the advertised authorization/token URLs and must never construct a Native-site OAuth endpoint.

### Cloud account routes (under `/wp-json/wpai-cloud/v1`)

| Purpose | Route | Method |
|---|---|---|
| List/register sites | `/sites` | GET / POST |
| Disconnect site | `/sites/{reg_id}` | DELETE |
| Mint/revoke account token | `/tokens`, `/tokens/{sha256}` | POST / DELETE |
| Account usage | `/usage` | GET |
| List licences | `/licenses` | GET |
| Activate licence in account cabinet | `/licenses/activate` | POST |
| Deactivate licence on a site | `/licenses/{lic_id}/deactivate` | POST |
| Check site compatibility | `/connection-check?home={https-url}` | GET |
| Site entitlement/foundation | `/sites/{reg_id}/foundation` | GET |
| Account ledger | `/ledger` | GET |
| Pairing descriptor | `/pairing/request?state={state}` | GET |

### Site-authenticated Cloud routes

| Purpose | Route | Method |
|---|---|---|
| Signed usage projection | `/wp-json/wpai-cloud/v1/site/usage` | POST |
| Activate customer-entered licence key | `/wp-json/wpai-cloud/v1/site/license/activate` | POST |

These calls use the pairing-derived site `status_key`, not a browser cookie or general Cloud bearer. The licence request also carries `license_key`. Cloud derives account, site and plan.

### Native WordPress routes

| Purpose | Route | Method | Access |
|---|---|---|---|
| Internal MCP executor | `/wp-json/wpai-ai/mcp` | POST; GET info | Fresh Cloud-signed assertion |
| Pairing capability probe | `/wp-json/okean-ai/v1/pairing/capabilities` | GET | Public, read-only |
| Pairing code issuance | `/wp-json/okean-ai/v1/pairing/exchange` | POST | HTTPS + authenticated WP admin + trusted Cloud-origin flow |
| MCP status | `/wp-json/okean-ai/v1/mcp/status` | GET | WP administrator |
| Licence status | `/wp-json/okean-ai/v1/license/status` | GET | WP administrator |
| Auth diagnostics | `/wp-json/okean-ai/v1/auth/status` | GET | WP administrator |
| Diagnostics | `/wp-json/okean-ai/v1/diagnostics` | GET | WP administrator |
| Sandbox list/create | `/wp-json/okean-ai/v1/sandbox` | GET / POST | WP administrator or authenticated Cloud dispatch |
| Sandbox lifecycle | `/wp-json/okean-ai/v1/sandbox/{id}/{approve|reject|apply|rollback}` | POST | Human admin or explicitly authorized AI Lifecycle Control principal |
| Read, execution, Elementor, WooCommerce, media, menus, files | `/wp-json/okean-ai/v1/...` | GET / POST | WP administrator or authenticated Cloud dispatch |

The Native namespace `/wp-json/okean-ai/v1` remains the internal administration/pairing API. It is not a public MCP endpoint and contains no local OAuth or local entitlement authority. The old MCP route `/wp-json/okean-ai/mcp` must not be registered or used.

## Browser pairing sequence

1. Install and activate Native. The site must have a valid public HTTPS URL and certificate.
2. Click **Connect site** in the Native dashboard. It opens the Cloud portal at `https://wpaiadmin.ru/wpai-cloud/connect?home={site-url}`; this is browser onboarding, not the MCP protocol URL.
3. Sign in to the Cloud account and select the site. Cloud checks compatibility and probes `/wp-json/okean-ai/v1/pairing/capabilities`.
4. Cloud provisions a new account's Free baseline: 50 actions per Moscow calendar day.
5. Cloud creates a short-lived one-use state and PKCE verifier/challenge. The browser is redirected to `/wp-admin/admin-post.php?action=oai_gateway_pair&state=...`.
6. Native requires HTTPS, a logged-in WordPress administrator and a trusted Cloud-origin referrer. The existing WP admin session proves site ownership; Native issues a short-lived one-use pairing code.
7. Browser returns to the Cloud pairing callback. Cloud exchanges the code with Native over HTTPS, verifies PKCE, registers the site under the signed-in Cloud account and stores the site credential encrypted.
8. Cloud returns to the cabinet. Native stores the paired credential and signed usage-projection metadata; it does not create a local plan.
9. AI clients separately complete OAuth authorization at Cloud Core and receive Cloud-owned access/refresh tokens with selected site and scopes.

The public AI-client endpoint is `https://wpaiadmin.ru/mcp`. The browser connect portal is `https://wpaiadmin.ru/wpai-cloud/connect?home={site-url}`. They are different interfaces.

## Runtime dispatch sequence

1. AI client sends JSON-RPC to Cloud `/mcp` with its Cloud OAuth bearer.
2. Cloud authenticates grant, account eligibility, site ownership, scope, quota and idempotency key.
3. Cloud reserves quota before billable dispatch.
4. Cloud sends the selected request to Native `/wp-json/wpai-ai/mcp` with a short-lived Ed25519 assertion.
5. Assertion binds issuer, audience, owner, registered site ID, site URL, key ID, scope, purpose, issue/expiry time, one-use `jti`, and SHA-256 of the exact request body. Native verifies active pairing key and rejects replay.
6. Native enforces local WordPress permissions and lifecycle policy, executes the tool and returns JSON-RPC.
7. Cloud validates response, settles confirmed successful billable work and records ledger/receipt. Unknown write outcomes are held for reconciliation; never retry with a new idempotency key.

The Native executor is network-reachable because Cloud must call it. Its security boundary is cryptographic authorization, not route obscurity. A direct AI client request without a fresh body-bound Cloud assertion must fail closed.

## AI Lifecycle Control and approval

- **Disabled by default:** AI can inspect, plan and create sandbox proposals, but cannot approve/apply/reject/rollback. A human administrator performs those actions in wp-admin.
- **Explicitly enabled by an administrator:** AI may perform the configured lifecycle actions for that same authenticated administrator principal through the normal guarded lifecycle.
- Enabling for one administrator never authorizes another principal.
- Operation ownership, approved snapshot integrity, expiry, conflict checks, verification and audit receipts remain mandatory in either mode.
- Test Automation is a separate narrower scope and must not silently fall through to broader permissions.

Lifecycle: `SANDBOX → DIFF → human approval by default OR principal-bound AI Lifecycle Control → APPLY → VERIFY → RECEIPT`. Rollback remains guarded and audited. AI Lifecycle Control must not be globally hard-disabled.

## Free and paid key lifecycle

A new Cloud account receives a server-issued Free entitlement of 50 actions/day. Native must not fabricate a local Free status before pairing and confirmation of the Cloud projection. After verified purchase, Cloud issues a paid licence key to the registered customer. The customer enters it in Native's **Tariff and licence** section; Native submits it to `/wp-json/wpai-cloud/v1/site/license/activate` using the pairing-derived site key. Cloud validates owner, site, key, plan and activation limits and returns a signed projection. Native never grants a paid plan locally. Expiry, suspension, revocation and deactivation are enforced by Cloud.

## Release gates

Public AI clients use only Cloud MCP/OAuth; Native has no local OAuth or tariff fallback and no separate MCP enable/disable switch. Pairing is Cloud-initiated and requires a logged-in WP administrator over HTTPS. Signed dispatch is request-bound, short-lived and single-use. Free provisioning, paid activation, disconnect/reconnect, refresh rotation, replay rejection, revoked-site rejection and quota reconciliation require regression coverage. No production rollout before disposable staging end-to-end verification.
