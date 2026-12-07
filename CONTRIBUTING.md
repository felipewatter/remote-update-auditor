# Contributing

Use a branch and pull request. Explain the problem, reproduce it with synthetic data, and add regression assertions where feasible. Keep PHP 7.4 syntax compatibility and do not introduce runtime dependencies without review. Follow WordPress conventions for input validation, escaping, capabilities and nonces. Preserve read-only behavior toward native update caches; never add arbitrary outbound destinations, hidden telemetry or silent update installation.

Run `php tests/test.php`, PHP lint, `node --check remote-update-auditor/assets/admin.js`, and `python3 scripts/build_release.py` before opening a PR. See `docs/TESTING.md` for integration verification. Describe manual tests actually run; do not claim production validation from mocks. Keep the three version declarations synchronized for a new release. Update CHANGELOG and release notes. Avoid uploading production exports and report security vulnerabilities privately as documented in SECURITY.md.

Contributions are licensed under GPL-2.0-or-later.
