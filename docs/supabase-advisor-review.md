# Hosted RLS helper advisor investigation

Read-only inspection on 2026-12-13 targeted only `merotask` (`esjbiigkmoumlgyuylcs`). No hosted function, permission, trigger, table or migration was changed.

## Evidence and root cause

Both current findings concern `public.rls_auto_enable()`: [anonymous EXECUTE](https://supabase.com/docs/guides/database/database-linter?lint=0028_anon_security_definer_function_executable) and [authenticated EXECUTE](https://supabase.com/docs/guides/database/database-linter?lint=0029_authenticated_security_definer_function_executable).

Catalog metadata shows PL/pgSQL, `event_trigger` return type, SECURITY DEFINER, owner `postgres` and fixed `search_path=pg_catalog`. `postgres` has BYPASSRLS; API roles do not. The function ACL is null, so default PostgreSQL function privileges include PUBLIC EXECUTE. Both API roles consequently pass `has_function_privilege(..., 'EXECUTE')` through PUBLIC, not explicit role-specific grants.

Enabled event trigger `ensure_rls` depends on it, is owned by `postgres` and fires at `ddl_command_end` for CREATE TABLE, CREATE TABLE AS and SELECT INTO. The body limits changes to public-schema tables, resolves table names from catalogs and quotes identifiers with `%I` when enabling RLS. Normal dependencies include PL/pgSQL and the public schema; it has no extension membership or application migration history.

The installed body catches ALTER TABLE errors and logs without rethrowing. It therefore cannot prove that every table receives RLS. Future migrations must enable RLS explicitly and verify it independently.

## Origin and actual exposure

The pattern matches Supabase's opt-in [automatic-RLS event-trigger example](https://supabase.com/docs/guides/database/postgres/event-triggers); the local baseline lacks it. Ownership and catalog dependencies do not establish it as a Supabase-managed internal object or identify its original installer/time. Dashboard provisioning, SQL-editor setup or another privileged action cannot be distinguished from this evidence. Earlier “platform drift” descriptions mean an environment/helper difference, not proven platform ownership.

The excessive EXECUTE grant is real. However, an event-trigger function requires trigger context and cannot be called as an ordinary scalar function. API roles also lack CREATE on `public`, so they cannot normally generate its DDL events. The function accepts no arbitrary SQL input and constrains search_path/identifiers. This narrows demonstrated exposure compared with a normal public definer RPC; it does not justify unnecessary privileges.

No hosted RPC invocation or DDL probe was executed. The OpenAPI root was unavailable to the publishable key (HTTP 401), so RPC schema-cache visibility and authenticated invocation were not independently established. Auth settings connectivity remains HTTP 200. No successful privilege-escalation exploit or complete Data API assurance is claimed. PostgreSQL's trigger-context restriction is supported by [trigger-function documentation](https://www.postgresql.org/docs/17/plpgsql-trigger.html) and [upstream regression expectations](https://github.com/postgres/postgres/blob/master/src/test/regress/expected/event_trigger.out).

## Recommended remediation — separate approval required

Prepare a permission-only change revoking EXECUTE from PUBLIC and any explicitly granted API roles, retaining owner/required maintenance privileges. Revoking only `anon` and `authenticated` leaves PUBLIC inheritance intact. Preserve the definer behavior, fixed search_path, quoted identifiers and `ensure_rls` dependency; do not drop it or switch privileges blindly to silence warnings.

Before hosted application, reproduce the helper/trigger in an approved isolated test environment, validate DDL-role behavior after the proposed ACL change, compare exact definition/dependencies and obtain approval for the concrete SQL. Re-run advisors and effective-privilege checks afterward. Moving to a private schema is an alternative requiring broader dependency review; future default-grant changes are separate from repairing this existing object.

No remediation SQL was run or added as a migration. Both warnings remain open pending separate approval. Current application data routes do not depend on the helper.
