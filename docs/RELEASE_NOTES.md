## Remote Update Auditor 1.1.0 — Security Operations

- Opt-in scheduled audits, bounded local history, disappearance events, investigation priority, and administrative alerts.
- Independent vs native HTTP comparison, static callback hints and individual public catalog lookup.
- Exact-version plugin checksum / theme ZIP integrity checks, with optional scheduled rotation.
- Live, manual WPScan lookups (token in wp-config.php, no storage or export).
- Local CSV/PDF reports and SHA-256-verified manual download of the auditor's GitHub release.
- Node.js 24 checkout and exact workflow selection in the PowerShell publisher.

Install the attached plugin ZIP, not the automatic source archive. Backup and test in staging. New functionality is opt-in where it contacts additional providers. No automatic update installation, no proof of compromise or vulnerability, no independent security audit. Review README and SECURITY.md. Offline and disposable WordPress CI use controlled fixtures; live provider/hosting validation remains necessary.
