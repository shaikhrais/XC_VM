# I2 — opt-in MariaDB billing storage integration

The existing sandbox business store now supports MariaDB InnoDB with a fixed, additive schema for separately approved test databases named `xcvm_iptv_sandbox_*`. MariaDB defaults to disabled and requires the serving process environment `XCVM_IPTV_BILLING_MARIADB_SANDBOX=1` plus a correctly selected sandbox database. The actual XC_VM database is not modified. Schema creation is explicitly invoked by an authorized staging operator or CI; no runtime migration runs automatically.

Database write transactions serialize events on the subscription row, with global event, invoice and refund identifiers protected by unique constraints and binary comparison. Multi-query reads use consistent snapshots. The existing SQLite test implementation remains supported. The native account read-model bridge derives an opaque `line-<id>` key from an already verified native local player line, excludes external, disabled, expired and unlinked identities, and never copies credentials or trusts a client-selected account ID. It does not authenticate sessions itself and is not registered as a customer endpoint yet.

The dedicated CI suite uses disposable MariaDB 11.4 and a uniquely named throwaway database, applies the idempotent schema, tests transactions, scopes and 16 concurrent duplicate deliveries, and deletes only that generated test database. Real payment-provider credentials/SDK sandbox, native customer controllers, real database migration/backup and approved entitlement policy remain gated by I4/I5. No real payment or line activation occurs.

## Verified CI

[Run 48924607011](https://github.com/shaikhrais/XC_VM/actions/runs/48924607011): all 20 MariaDB/native scope checks passed, 16 concurrent processes applied exactly one invoice, previous SQLite/business/security checks and 36 native PHPUnit tests/89 assertions passed. First run exposed a test class-loading issue; fixed in the tested commit.
