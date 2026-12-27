# Recovery roundtrip smoke

This standalone test exercises a normal restore from a synthetic snapshot. It checks managed file replacement, preservation of unmanaged files and clearance of maintenance mode. The full database fixture additionally checks restoration of Unicode, binary and null fields, removal of obsolete fixture tables, and restoration of foreign-key checks. It does not claim a production backup was restored.

For an isolated local filesystem check:

```sh
php tests/recovery-roundtrip-smoke.php --files-only
```

Full database testing requires an independent disposable CI database service at `127.0.0.1:3306` with a fresh empty schema named `nexora_recovery_fixture`, a user `nexora` with password `fixture` scoped to that schema, and PHP PDO MySQL and ZIP extensions. Never point this check at an existing store or a shared database schema: restoring a snapshot replaces the fixture tables. The command refuses to proceed unless both explicit CI opt-in flags are set and the dedicated fixture schema is empty.

```sh
CI=true NEXORA_RECOVERY_FIXTURE=1 php tests/recovery-roundtrip-smoke.php
```

The fixture service must be discarded after the run. The temporary filesystem fixture is removed by the test. This smoke does not add Twig preview versions, modify production code, or replace the existing standalone recovery and release gates.
