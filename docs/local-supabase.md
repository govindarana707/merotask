# Local Supabase development

## Isolation and versions

Run commands from `C:\laragon\www\merotask`. This checkout uses project ID `merotask-local`, PostgreSQL major version 17 and Supabase CLI **2.122.0** with Docker Desktop's Linux engine (verified Docker client/server **29.10.1**, WSL2). Phase 1.4 adds an exact hosted MeroTask link and explicit PHP local/hosted selection; see [migration workflow](supabase-migrations.md). The hosted `.env` remains unchanged. Local HTTP requires explicit development mode; authentication remains unimplemented.

Before setup, PATH, MeroTask npm dependencies, global npm dependencies, neighboring project binaries and the npm cache were inspected. MeroTask had no npm manifest or CLI dependency. Compatible Windows CLI binaries existed in the npm cache and SanIE tooling. The npm-cache 2.122.0 binary was copied into Git-ignored `supabase/.tools/supabase.exe`; no package was installed and SanIE files were not changed. The binary's SHA-256 is `F51F287379F72F8D3CDF8469836FD1474141E57F9935A6FB8EDD0F60BDB4995E`.

The binary is not committed. On another machine, reuse an existing official CLI 2.122.0 executable by setting `$env:MEROTASK_SUPABASE_CLI` to its absolute path, or copy it to `supabase/.tools/supabase.exe`. If unavailable, use an [official Windows installation method](https://supabase.com/docs/guides/local-development/cli/getting-started) and explicitly select version 2.122.0. Do not install an unpinned latest version: CLI v3 changes targeting, configuration and flags. Review and update the wrapper/config together before changing versions. The wrapper checks the CLI version and project ID before running.

## Ports and endpoints

All ports 59420–59429 were successfully bound and released during preflight and were outside Windows' IPv4/IPv6 excluded TCP ranges. SanIE retains ports 58421–58423 and its own project/network/volumes.

| Service | Local endpoint or reserved port |
| --- | --- |
| API gateway | http://127.0.0.1:59421 |
| REST | http://127.0.0.1:59421/rest/v1/ |
| Auth | http://127.0.0.1:59421/auth/v1/ |
| Studio | http://127.0.0.1:59423 |
| Mail testing UI | http://127.0.0.1:59424 |
| PostgreSQL | `127.0.0.1:59422` (credentials omitted) |
| Shadow PostgreSQL | `59420`, used on demand by schema diff tooling |
| Test SMTP / POP3 | `59425` / `59426` |
| Analytics | `59427`, disabled (see verification note below) |
| Edge runtime inspector | `59428`, configured for debugging on demand |
| Pooler | `59429`, disabled |

Other services communicate on the isolated `supabase_network_merotask-local` network rather than taking SanIE's host ports. Docker may publish enabled ports on all interfaces by default; these are development services, not a production deployment. Default local Auth redirect settings are scaffolding only and must be reviewed when authentication is implemented. Seeds are explicitly disabled; no application migration or table is included.

Optional analytics/log collection is disabled in config. During verification, Vector repeatedly exited because its Docker Desktop host endpoint resolved to an unreachable IPv6 address on port 2375. This does not block Auth, REST, Realtime, Storage, Studio, mail testing or Edge Runtime. Global Docker settings and SanIE were left unchanged. Revisit analytics separately if local log ingestion becomes a requirement; do not expose the Docker daemon to work around it.

## Startup, status and shutdown

The wrapper uses an explicit absolute workdir and captures raw CLI output in memory because start/status can print credentials. It reports fixed outcomes and allowlisted loopback URLs only, and never writes raw output to disk. Start/Status also reject unhealthy or non-running project containers. It can be invoked from any working directory by using its absolute path.

```powershell
.\scripts\supabase-local.ps1 -Action Start
.\scripts\supabase-local.ps1 -Action Status
.\scripts\supabase-local.ps1 -Action Stop
```

Startup may take several minutes while Docker pulls images. Stop targets **only** `merotask-local` and preserves its data volumes; Start reuses them. Do not use `stop --all`, `--no-backup`, Docker pruning or database reset for this workflow. Do not share SanIE's Docker network or reuse its project ID.

To inspect container health without printing environment variables or credentials:

```powershell
docker ps -a --filter 'label=com.supabase.cli.project=merotask-local' --format '{{.Names}} | {{.Status}} | {{.Ports}}'
```

Keep generated state, local environment files and CLI binaries ignored by Git. Do not print raw CLI status, inspect container environment variables or paste database URLs/keys into chat, logs or commits. Avoid `--debug` when handling credentials. No credentials are required in tracked configuration.

## Future local migrations

These commands are documented for later approved schema work; setup itself creates no application migrations. They are explicitly local under CLI 2.122.0:

```powershell
# Create an empty timestamped SQL migration using the CLI:
.\scripts\supabase-local.ps1 -Action MigrationNew -Name add_profiles
# Read local migration history:
.\scripts\supabase-local.ps1 -Action MigrationList
# Validate which migrations would run without applying them:
.\scripts\supabase-local.ps1 -Action MigrationPreview
# Apply reviewed pending migrations without a destructive reset:
.\scripts\supabase-local.ps1 -Action MigrationUp
```

The wrapper suppresses raw migration output as well; review SQL files under `supabase/migrations/` and inspect local metadata for exact results. Keep UTC timestamps, UUID ownership and per-user RLS/grants in future migrations. The MySQL `database/schema.sql` is not compatible with PostgreSQL and is not imported. Hosted checks now use the separately guarded [migration workflow](supabase-migrations.md); local setup never deploys hosted SQL.

## Verification

Phase 1.3 verification on 2026-12-13, before hosted linking: the credential-safe wrapper completed Start/Status and a non-destructive Stop/Start cycle. All ten configured containers were running; every container with a Docker health check was healthy. Read-only Auth/REST/Storage and Studio/mail UI checks returned HTTP 200, and SMTP/POP3 accepted TCP connections. PostgreSQL reported 17.11 and UTC, with zero application tables in `public`, no application migration files and no application migration history table. Local migration listing and dry-run preview succeeded without applying SQL. Existing PHP transport/API foundation tests and PowerShell syntax checks passed.

The hosted `.env` and four unrelated auth files were verified byte-identical. SanIE's seven container IDs/start times were unchanged, and existing networks/volumes plus MeroTask's data volumes were retained. No hosted link metadata was created. Binaries and generated secret/state files are Git-ignored.

## Official references

- [CLI installation and local development](https://supabase.com/docs/guides/local-development/cli/getting-started)
- [CLI configuration](https://supabase.com/docs/guides/local-development/cli/config)
- [CLI v3 changes and v2 compatibility](https://supabase.com/changelog/supabase-cli-v3)
- [Database migrations](https://supabase.com/docs/guides/local-development/database-migrations)

The installed CLI's `--help`, `init --help`, `start --help`, `stop --help`, `status --help`, `migration new/up/list --help` and `db push --help` were checked so this guide does not assume v3 defaults.
