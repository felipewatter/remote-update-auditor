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
