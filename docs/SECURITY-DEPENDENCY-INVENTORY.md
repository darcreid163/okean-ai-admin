# Dependency security inventory — issue #299

Baseline: 2d55bd61ad06fb99a24dbf10691b6ed3f30f03f2 (2026-12-16).

The complete Git tree returned no Composer, npm, Python requirements, Yarn or pnpm manifests/lockfiles. This is not a vulnerability scan or proof of absence of vendored code. THIRD-PARTY.md states no third-party source is shipped in Native; that declaration dates to 2026-10-20 and needs reconfirmation for both release ZIPs.

| Component | Evidence required before release |
|---|---|
| Native and Cloud ZIP | Exact commit, SHA256, file inventory, identify bundled third-party code and versions |
| WordPress core | Installed and supported versions, upstream security advisories |
| PHP runtime/extensions | Actual production versions, vendor support and advisories |
| WooCommerce, Elementor, Woodmart | Actual installed versions, upstream advisories and compatibility tests |
| CI tools and actions | Exact action SHAs, scanner versions, dependency provenance |
| External services | OAuth/MCP, payment and media integration trust boundaries; no live credentials in CI |

If a supported dependency manifest or SBOM is found, run OSV against it and retain redacted results. An empty inventory is not a passing OSV scan. Record affected version ranges, remediation, exceptions and evidence. No active production scanning or deployment is authorized by this document.
