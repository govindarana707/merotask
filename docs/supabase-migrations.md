# Migration workflow and environment separation

## Identities and source of truth

Use Supabase CLI **2.122.0** from `supabase/.tools/supabase.exe` (or `MEROTASK_SUPABASE_CLI`). The local project is **merotask-local**; the only hosted target is **merotask**, ref **esjbiigkmoumlgyuylcs**. Local ports and optional analytics limitations are documented in [local setup](local-supabase.md). Linking stores ignored CLI metadata; it does not change the local project ID, PHP configuration or hosted schema.

`supabase/migrations/` is the Git-tracked source of truth for future application SQL. Its empty baseline contains only `.gitkeep`: no dummy migration, legacy MySQL import or business schema is needed. Supabase-managed Auth/Storage/internal objects are platform infrastructure, not application migrations. Never deploy generated schema diffs blindly.

## Secure CLI authentication and linking

Keep a MeroTask-authorized personal access token in ignored `.env.cli`, using the setting name `SUPABASE_ACCESS_TOKEN`. Optionally provide `SUPABASE_DB_PASSWORD` there if direct database commands require it. Process variables take precedence. Never paste values into commands, chat, tracked files or logs. Restrict access to local environment files. Do not reuse or overwrite SanIE's saved CLI login; the workflow temporarily loads credentials for the process and restores its previous environment afterward. Supabase supports this environment-token authentication without `login`.

```powershell
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Link
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Identity
.\scripts\supabase-migrations.ps1 -Environment local -Action Identity
```

Every hosted action first reads the exact project's Management API identity and requires the expected ID, name and healthy status. It then checks ignored `supabase/.temp/project-ref` for the exact ref before database operations. Link itself uses the explicit expected ref. A wrong/unavailable identity, invalid credential or unexpected link fails closed. No unrelated project is queried. Local actions verify the configured project ID and running database container label.

The wrapper captures raw CLI output, pins `--agent no` for predictable parsing, prints only safe summaries and stores review artifacts under ignored `supabase/.temp/`. Do not publish these artifacts or raw status/debug output. The repository does not expose a hosted Apply action.

## PHP environment selection

| Selection | File | Required behavior |
| --- | --- | --- |
| `MEROTASK_ENV=hosted` (also the backward-compatible default) | existing `.env` | Exact MeroTask HTTPS origin; publishable key |
| `MEROTASK_ENV=local` | `.env.local` | `APP_ENV=development`; exact `http://127.0.0.1:59421`; local publishable key |

Copy `.env.local.example` to ignored `.env.local` and populate the local publishable key securely. The initial local key was obtained from captured CLI status without printing it. Keep hosted `.env` unchanged. Selection comes from the process, never a request/query parameter or a local file selecting itself. The selected file is read without mutating process settings; process values override file values. Local mode never reads hosted `.env` as a fallback. A mistakenly exported hosted URL in local mode, production local mode, or another project's URL fails validation. Only literal MeroTask loopback HTTP is allowed; redirects remain disabled, and hosted TLS verification remains enforced.

```powershell
php tests/php/supabase-connection-check.php --environment=local
php tests/php/supabase-connection-check.php --environment=hosted
php tests/php/supabase-environment-test.php
php tests/php/supabase-transport-test.php
php tests/php/api-foundation-test.php
```

Each connectivity check selects its environment explicitly and performs one read-only Auth settings request. It prints no response body or credentials. For the development PHP server, select local mode in that shell before starting it; remove the selection when finished:

```powershell
$env:MEROTASK_ENV = 'local'
php -S 127.0.0.1:8080 -t public
# After the server exits:
Remove-Item Env:MEROTASK_ENV
```

## Creating and verifying migrations

1. Create a branch/checkpoint and a new migration with CLI `migration new`, never an invented filename:
   `.\scripts\supabase-local.ps1 -Action MigrationNew -Name describe_schema_change`.
2. Write focused PostgreSQL SQL in `<UTC timestamp>_<lower_snake_case_description>.sql`. Include ownership, RLS, explicit grants, indexes and UTC timestamps with the schema change. No credentials or environment-specific secrets belong in SQL.
3. Review the SQL and run the local dry-run. Apply it only to the local stack using `.\scripts\supabase-local.ps1 -Action MigrationUp`. Run focused database/security tests and PHP regression tests. No destructive reset is required.
4. Inspect migration histories, schema drift and advisors using explicit targets:

```powershell
.\scripts\supabase-migrations.ps1 -Environment local -Action History
.\scripts\supabase-migrations.ps1 -Environment hosted -Action History
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Compare
.\scripts\supabase-migrations.ps1 -Environment local -Action Diff
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Diff
.\scripts\supabase-migrations.ps1 -Environment local -Action Advisors
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Advisors
.\scripts\supabase-migrations.ps1 -Environment local -Action Preview
.\scripts\supabase-migrations.ps1 -Environment hosted -Action Preview
```

History reports file/applied version counts and applied timestamps. Compare checks local/hosted applied histories; it intentionally flags differences rather than repairing them. Before deployment, a reviewed pending local suffix is expected; verify it matches the intended migration files and that the hosted history is their unchanged prefix. Extra hosted versions or modified applied files require investigation.

Diff uses `db diff --from migrations --to local|linked --schema public --output ...`, creating a shadow baseline on reserved port 59420. This may initialize platform objects in an isolated local shadow database, but only reads the live target. It does not apply SQL, repair history or save a migration. Its flattened SQL is for review, not a portable deployment script. Generated review files are `supabase/.temp/schema-diff-local.sql` and `schema-diff-hosted.sql`. Serialize diff operations because they share the shadow port. Advisor reports are `supabase/.temp/advisors-local.txt` and `advisors-hosted.txt`; the CLI may emit plain text or JSON, so review actual findings, not just command exit status. Linking also caches hosted service versions under `.temp`; a later shadow/start operation may download corresponding images. Do not restart or upgrade a running local database merely to make patch versions match.

Preview runs `db push --local|--linked --dry-run --skip-vault`. No migrations, seed data or vault updates are applied. No unqualified v2 `db push` command belongs in automation: v2 may default to a linked database, unlike v3.

## Approved hosted deployment (future work)

No hosted migration deployment is authorized or performed by Phase 1.4. For a future approved migration, freeze/review the exact SQL and Git commit, verify a recovery plan, run the checks above, and obtain approval for that concrete hosted change. Only then load credentials securely as above, recheck identity/link and use the following CLI 2.122.0 command with an explicit hosted target. Capture output instead of printing it:

```powershell
# Future approved deployment only; not part of the Phase 1.4 verification.
$cli = Join-Path (Get-Location) 'supabase/.tools/supabase.exe'
$oldToken = $env:SUPABASE_ACCESS_TOKEN
$oldPassword = $env:SUPABASE_DB_PASSWORD
try {
    foreach ($line in Get-Content .env.cli) {
        if ($line -match '^\s*(SUPABASE_ACCESS_TOKEN|SUPABASE_DB_PASSWORD)\s*=\s*(.*?)\s*$') {
            if (![Environment]::GetEnvironmentVariable($matches[1], 'Process')) {
                [Environment]::SetEnvironmentVariable($matches[1], $matches[2].Trim().Trim('"').Trim("'"), 'Process')
            }
        }
    }
    .\scripts\supabase-migrations.ps1 -Environment hosted -Action Identity
    .\scripts\supabase-migrations.ps1 -Environment hosted -Action Preview
    if (!(Test-Path supabase/.temp/project-ref) -or
        (Get-Content supabase/.temp/project-ref -Raw).Trim() -ne 'esjbiigkmoumlgyuylcs') {
        throw 'Hosted link mismatch.'
    }
    $deploymentOutput = & $cli db push --linked --skip-vault --yes --workdir (Get-Location).Path 2>&1
    if ($LASTEXITCODE -ne 0) { throw 'Hosted deployment failed; raw output withheld.' }
    'Approved hosted migration deployment completed.'
} finally {
    $env:SUPABASE_ACCESS_TOKEN = $oldToken
    $env:SUPABASE_DB_PASSWORD = $oldPassword
}
```

After deployment, compare histories again, run hosted advisors and perform read-only application verification. Do not add `--include-all`, `--include-seed`, `--include-roles`, a different ref or a connection URL to bypass a mismatch.

## Rollback and schema drift

Applied migrations are immutable: do not edit, rename, reorder or delete shared history. Prefer a new forward corrective migration, with a reviewed data-preservation plan and the same local testing/approval process. Data recovery from backups is a separate explicitly approved operation; do not assume reversing DDL restores deleted data. No automated down migration, destructive reset or history repair is provided here.

If Dashboard/manual SQL causes drift, stop deployment, capture a read-only diff, identify the source and decide whether to codify an intended application change in a new migration or reverse an accidental change through an approved correction. Never run `migration repair`, `db pull`, `db reset` or auto-apply a diff merely to make histories agree. A clean history is not proof of a clean schema.

The initial hosted `public.rls_auto_enable()` event-trigger helper is absent locally. Hosted default privileges also differ from the local platform baseline: the hosted defaults do not automatically grant ordinary table DML/sequence/function access to the API roles. These are known platform differences, not application migrations. Future application migrations must explicitly grant the intended operations and enforce RLS instead of relying on either environment's automatic grants. Preserve the helper and its existing security-advisor warnings in this phase; do not copy/drop it or change default privileges merely to force identical schemas. Reassess these documented exceptions when platform versions or actual application objects change.

## Phase 1.4 verification

Verified on 2026-12-13 with CLI 2.122.0: Management API identity and stored link match `merotask / esjbiigkmoumlgyuylcs`; the local container/config identify `merotask-local`. Git/local/hosted histories contain zero SQL migrations and both deployment dry-runs succeed. Local schema diff is empty; the hosted diff contains the helper/default-privilege differences above and no application tables. Local advisors report no issues; hosted advisors retain the two existing helper-execution warnings, without remediation. PHP local and hosted read-only checks return HTTP 200. PostgreSQL platform versions are 17.11 locally and 17.12 hosted; no version upgrade is performed on the running local stack.

## Official references

- [Migration workflow](https://supabase.com/docs/guides/local-development/database-migrations)
- [Project linking and authentication](https://supabase.com/docs/reference/cli/supabase-link)
- [CLI v2/v3 targeting differences](https://supabase.com/changelog/supabase-cli-v3)
- [Row Level Security](https://supabase.com/docs/guides/database/postgres/row-level-security)

Commands were checked against installed 2.122.0 `--help`; current reference pages may describe v3 syntax, so do not replace explicit `--local`/`--linked` flags without a reviewed CLI upgrade.
