# Isolated Cloud Core staging for WP AI Admin

This procedure is for validating the Native/Cloud pairing candidate without changing the production `wpaiadmin.ru` service.

## Required isolation

- Use a separate HTTPS hostname for the staging Cloud Core WordPress instance, for example `https://cloud-staging.example.com`.
- Use a separate WordPress database and a separate staging copy of the Cloud Core plugin.
- Do not copy production signing keys, vault keys, OAuth secrets, payment credentials, or production database records into staging.
- Use a separate test Native WordPress site. Do not point a production Native installation at staging.
- The staging hostname must be a publicly valid HTTPS domain. Pairing deliberately rejects HTTP and invalid/non-public hostnames.

## Cloud Core staging wp-config.php

Set the public MCP aliases to the staging host before activating Cloud Core:

```php
define('WP_AI_CLOUD_PUBLIC_MCP_URL', 'https://cloud-staging.example.com/mcp');
define('WP_AI_CLOUD_PUBLIC_SSE_URL', 'https://cloud-staging.example.com/sse');
```

The staging web server/WordPress rewrite must serve the Cloud Core `/mcp` and `/sse` aliases. The internal pairing API remains under `/wp-json/wpai-cloud/v1/`.

## Test Native site's wp-config.php

Set the Native pairing gateway to the exact Cloud Core WordPress home URL (no trailing slash):

```php
define('WPAI_CLOUD_GATEWAY_URL', 'https://cloud-staging.example.com');
```

If WordPress is installed in a subdirectory, include that path in the value exactly as returned by the Cloud Core `home_url('/')`.

When this constant is absent, Native keeps the production default `https://wpaiadmin.ru`. Invalid overrides fail closed; only HTTPS URLs without credentials, query strings, fragments, or non-443 ports are accepted.

## Required validation sequence

1. Install Cloud Core candidate only on the isolated staging Cloud Core WordPress instance.
2. Install Native candidate only on the isolated test client site.
3. Sign in to the test client site as a WordPress administrator.
4. Start connection from the staging Cloud Core portal.
5. Verify the browser returns to the staging Cloud Core callback and the site appears as connected.
6. Verify MCP read tools work through staging.
7. Verify account entitlement/quota denial is enforced centrally by staging Cloud Core.
8. Verify writes still use the sandbox/approval/apply lifecycle and that a revoked/disconnected site is denied.
9. Verify disconnect/reconnect and retry behavior.
10. Confirm the production endpoint and production database were not modified.

Do not deploy this candidate to production until the complete sequence passes on staging and a separate production rollout is approved.
