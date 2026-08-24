# Database Monitor least-privilege accounts

Use a dedicated, read-only account for every monitored database server. Do not use `postgres`, `root`, a database owner, or an application write account.

## PostgreSQL

For standard connectivity, activity, lock, database statistics, table statistics, and replication visibility, create a login role and grant the predefined monitoring role:

```sql
CREATE ROLE opscore_monitor LOGIN PASSWORD 'use-a-secret-manager';
GRANT CONNECT ON DATABASE postgres TO opscore_monitor;
GRANT pg_monitor TO opscore_monitor;
```

`pg_monitor` provides the normal statistics visibility used by the PostgreSQL adapter. It does not grant superuser, role-management, schema changes, data writes, termination, or vacuum privileges. If query text must be protected more tightly, use `pg_read_all_stats` only after a DBA review and restrict application access to the Database Monitor module.

The monitor only issues observational queries: `SELECT 1`, `pg_stat_activity`, `pg_stat_database`, `pg_locks`, `pg_stat_user_tables`, `pg_database`, and optional `pg_stat_statements` / replication statistics. It never executes `pg_terminate_backend`, DDL, `VACUUM FULL`, index creation, or configuration changes.

## MySQL

Create a dedicated account scoped to the monitoring host. Grant only the visibility needed by the enabled collectors:

```sql
CREATE USER 'opscore_monitor'@'monitor-host' IDENTIFIED BY 'use-a-secret-manager';
GRANT PROCESS, REPLICATION CLIENT, SHOW DATABASES, SELECT ON *.* TO 'opscore_monitor'@'monitor-host';
```

For installations where `performance_schema` access is restricted, grant only the required `SELECT` access to `performance_schema` and `information_schema`. Review privileges with the DBA for each MySQL version and do not grant `SUPER`, `SYSTEM_USER`, `FILE`, `SHUTDOWN`, `CREATE`, `ALTER`, `DROP`, or write privileges.
