# Security policy / Política de segurança

## Supported version

| Version | Status |
|---|---|
| 1.0.x | Initial release series; best-effort fixes |

## Reporting

Use GitHub's private vulnerability reporting (Security → Report a vulnerability) **if enabled** on the repository. If unavailable, contact the maintainer through a private channel listed on the [GitHub profile](https://github.com/felipewatter), if one is available, and ask for a secure reporting channel. Do not open a public issue with exploit details, credentials, production JSON or private infrastructure identifiers. No response-time SLA is promised.

Include versions, a minimal sanitized reproducer, impact, prerequisites and suggested mitigation. Do not test third-party sites without authorization. Coordinate public disclosure with the maintainer.

## Security boundaries

The tool assumes a trustworthy WordPress core, PHP execution environment, storage and privileged operator. Other PHP code can modify hooks, transport, cache and the audit itself. Direct cURL bypasses WP HTTP hooks, not the OS, DNS, CA store or network. Respect explicit WordPress outbound restrictions. The tool does not guarantee that an update is safe or authentic, does not determine malicious intent, and does not remediate. Native updates may come from commercial feeds, forked packages or licensed services. Report data is internal operational evidence and must be sanitized before sharing.

Controls: fixed HTTPS endpoints, TLS verification, redirects disabled, response limits, restricted unserialization classes and depth, escaped output, POST-only administrative actions with capability checks and nonce. No independent security assessment has been performed.

## v1.1.0 — Expanded threat model

Scheduled traffic is opt-in. Each audit stores a bounded snapshot locally; do not publish live site reports. Integrity checks are read-only and bounded; exact-version public references may be absent, malicious local PHP may defeat in-process inspection, MD5 is weak, and matching hashes do not guarantee trust. Theme ZIPs are not extracted. Do not use the WPScan token on an untrusted site: native HTTP filters/proxies can observe it. Configure RUA_WPSCAN_TOKEN only in wp-config.php, never Git; provider data is queried live on demand and not persisted/cached/exported (see https://wpscan.com/api/). GitHub asset digests are not independent signatures. The plugin never auto-installs an update. Admin exports contain internal paths/versions and require authorization. CSV values that resemble formulas are neutralized. Uninstall clears settings, retained data and cron. Scheduled runs lack authenticated UI context. No production inventory is committed.
