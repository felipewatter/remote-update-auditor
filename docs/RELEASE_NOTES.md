## Remote Update Auditor 1.0.0

Initial public distribution of the WordPress update visibility auditor.

- Independent public update lookup and raw/filtered transient comparison.
- Hook attribution, environment diagnostics, local JSON report and admin UI (PT-BR).
- No update installation or automatic remediation; private vendor feeds remain out of scope.
- Offline regression suite (53 assertions), CI, bilingual documentation, deterministic packaging.

### Installation

Download `remote-update-auditor-1.0.0.zip` (the installable plugin asset, not the automatic source archive). Verify `SHA256SUMS.txt` and install through WordPress Plugins → Add New → Upload Plugin. See README and SECURITY.md.

### Validation limits

Offline tests are simulated; live WordPress and actual cURL behavior remain to be validated. A discrepancy is not proof of compromise. No independent audit has been performed.
