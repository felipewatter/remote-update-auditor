# Remote Update Auditor

**Independent WordPress plugin and theme update visibility auditing.**

[Português](README.md) · [Releases](https://github.com/felipewatter/remote-update-auditor/releases) · [Security](SECURITY.md)

The WordPress update dashboard depends on remote responses, stored transients, object cache, read/write filters, permissions and UI logic. This project compares a fresh WordPress.org response, raw stored update data and the standard transient read. It also inspects relevant callbacks and environment signals. A discrepancy is an investigation lead, not proof of compromise or intentional suppression.

![Architecture](docs/architecture.svg)

## Features and scope

- Installed plugins/themes inventory, including inactive components.
- Fixed HTTPS update-check endpoints; direct cURL transport when possible, with WordPress HTTP fallback explicitly marked as non-independent.
- TLS verification, no redirects, 4 MiB response limit and respect for explicit WordPress egress policy.
- Raw DB/object-cache snapshot vs filtered transient snapshot; native badge count comparison.
- Version comparison, callback attribution (file, line, priority), cron and permissions, MU-plugins and drop-ins.
- Portuguese admin UI, local latest report, JSON download and removal. Multisite administration restricted to authorized super administrators.
- No update installation, automatic remediation, CVE lookup, scheduled scanning or developer telemetry.

## Installation

Declared minimum: WordPress 6.1, PHP 7.4. Use supported PHP versions in production. Download the installable `remote-update-auditor-X.Y.Z.zip` and `SHA256SUMS.txt` from GitHub Releases (not GitHub's automatically generated source ZIP). Verify the hash. Upload via Plugins → Add New → Upload Plugin, activate, then Tools → Auditoria de atualizações. Multisite: Network Admin → Settings → Auditoria de atualizações. Run a manual scan. The plugin sets `Update URI: false`; upgrades through GitHub are manual.

## Statuses

| Code | Meaning |
|---|---|
| `mismatch` | Public API reports a newer version than the standard transient read |
| `update` | Public update also appears in the standard transient |
| `current` | Explicit public `no_update` entry, not evidence of zero vulnerabilities |
| `native` | Native update without public confirmation |
| `external` | Explicit external or disabled Update URI |
| `unknown` | No conclusive matching public identifier |
| `error` | Public check failed |

`raw_diff` indicates a newer version in raw storage than the normal transient read. Hooks are inventoried, not automatically disabled. Vendor-specific feeds and licenses must be checked separately. The tool does not inspect the actual rendering of every admin page and cannot trust a compromised PHP process, WordPress core or infrastructure.

## Privacy

Manual scanning sends eligible component identifiers, versions, public headers, language and WP version to WordPress.org. The endpoint can observe network metadata. No credentials or license keys are intentionally sent. The most recent report is stored locally; it can disclose software inventory and callback details. Never post production reports publicly.

## Development

```sh
php tests/test.php
find remote-update-auditor tests -name '*.php' -print0 | xargs -0 -n1 php -l
node --check remote-update-auditor/assets/admin.js
python3 scripts/build_release.py
```

53 offline assertions use WordPress fixtures, not a live WordPress instance. CI is configured for PHP 7.4 and 8.1–8.4, JS syntax and reproducible ZIP checks. A version tag triggers release creation only after checks succeed. Live WordPress and actual cURL behavior have not yet been validated. See [test plan](docs/TESTING.md), [architecture](docs/ARCHITECTURE.md) and [incident triage](docs/RUNBOOK.md).

**Author:** [Felipe Silva](https://github.com/felipewatter) / Remote Tech. GPL-2.0-or-later. Experimental; no independent security audit or guarantee of detection.
