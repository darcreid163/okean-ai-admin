# Cloud Core public MCP and Native execution boundary

This document is a release acceptance contract for the Cloud-only authorization architecture.

## Canonical public entry point

The only MCP endpoint advertised to AI clients is:

- `https://wpaiadmin.ru/mcp`

OAuth discovery, authorization, token issuance, refresh, revocation, account eligibility, site grants, license state, tariff policy, quota reservations, settlement and usage ledger are Cloud Core responsibilities. Native must not publish a second OAuth server or a client-facing MCP onboarding flow.

## Internal executor transport

Cloud Core dispatches a selected site's command to the Native executor at:

- `https://<paired-wordpress-site>/wp-json/wpai-ai/mcp`

This is an internal server-to-server transport path, not an alternative AI-client endpoint. It is not a trusted client credential or a user login mechanism. Native must reject requests unless all of the following hold:

1. Authorization is a Cloud Core Ed25519 signed assertion.
2. Issuer and audience are exactly the Cloud Core / Native contract values.
3. Site URL, paired account owner, active pairing public key and key id match.
4. The signature is bound to the exact raw JSON-RPC request body hash.
5. The assertion is short-lived and within the allowed clock skew.
6. Its unique `jti` is claimed atomically once; a replay is rejected.
7. Scope and purpose match the exact requested MCP method and tool.
8. The Native site is still paired and the administrator credential remains valid.

A direct client call to the Native URL without a fresh, body-bound Cloud assertion must fail closed. Native must never accept local OAuth, local bearer tokens, Application Passwords or local tariff/quota credentials as an alternative MCP authorization path.

## Mandatory human approval

MCP may read, inspect, plan and create sandbox proposals. By default AI Lifecycle Control is disabled, so human wp-admin approval is required. Only after a site administrator explicitly enables AI Lifecycle Control for the authenticated administrator identity may the AI perform the configured lifecycle transitions. Dangerous changes must follow:

`SANDBOX → DIFF → HUMAN APPROVAL IN WP-ADMIN → APPLY → VERIFY → RECEIPT`

Rollback is an administrator-controlled lifecycle action and must remain available from the authenticated WordPress admin interface. MCP must not approve, apply, reject or rollback an operation, including when AI Lifecycle Control or Test Automation flags are enabled. Those flags must not override the mandatory human confirmation boundary.

## Release gates

- Public OAuth metadata and MCP discovery identify only the Cloud Core public origin.
- Native local OAuth and local MCP enable/disable UI are absent.
- All quota reservations and charges are made by Cloud Core; Native local metering is bypassed only for authenticated Cloud dispatch.
- Pairing and disconnect are initiated from the Cloud Core account portal.
- Signed dispatch, request binding, expiry, replay rejection and revoked-pairing rejection have regression coverage.
- Native lifecycle actions through MCP fail with an explicit human-approval-required response.
- Human wp-admin approval, Apply, Verify and Rollback workflows remain covered independently.
- No production rollout before disposable staging end-to-end verification.

The internal Native route may be reachable at the network layer because Cloud Core must call it. Its security boundary is cryptographic authorization, not obscurity of the REST path. It must never become a second public AI-client entry point.
