# Changelog

## 3.0.0 (2026-12-21)

- Serialize schema initialization and roll back partial changes on failure.
- Create parent directories lazily and allow a per-connection busy timeout.
- Reject empty SQL and require exceptions for failed commands.
- Remove manual escaping, public native handle access and the generated autoloader.
- Make the schema constructor and initialization workflow final.

See [Upgrading from 2.x](README.md#upgrading-from-2x) for migration instructions.
