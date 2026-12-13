param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('local', 'hosted')]
    [string]$Environment,
    [ValidateSet('Identity', 'Link', 'History', 'Compare', 'Diff', 'Advisors', 'Preview')]
    [string]$Action = 'Identity'
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$expectedRef = 'esjbiigkmoumlgyuylcs'
$cli = Join-Path $projectRoot 'supabase/.tools/supabase.exe'
if ($env:MEROTASK_SUPABASE_CLI) { $cli = $env:MEROTASK_SUPABASE_CLI }
if (!(Test-Path -LiteralPath $cli -PathType Leaf)) { throw 'Pinned Supabase CLI is missing.' }
$version = & $cli --version 2>&1
if ($LASTEXITCODE -ne 0 -or (($version | ForEach-Object { [string]$_ }) -join '').Trim() -ne '2.122.0') {
    throw 'Supabase CLI 2.122.0 is required.'
}
$config = [IO.File]::ReadAllText((Join-Path $projectRoot 'supabase/config.toml'))
if ($config -notmatch '(?m)^project_id\s*=\s*"merotask-local"\s*$') {
    throw 'Local project identity mismatch.'
}

function Invoke-ScopedCli([string[]]$CliArguments) {
    $previousPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $PSNativeCommandUseErrorActionPreference = $false
        $result = & $cli @CliArguments --workdir $projectRoot --agent no 2>&1
        $resultCode = $LASTEXITCODE
    } finally { $ErrorActionPreference = $previousPreference }
    if ($resultCode -ne 0) {
        throw "Supabase CLI operation failed (exit $resultCode). Raw output withheld; check project permissions, database access and network connectivity."
    }
    return (($result | ForEach-Object { [string]$_ }) -join "`n")
}

function Get-MigrationHistory([string]$Target) {
    $targetFlag = if ($Target -eq 'local') { '--local' } else { '--linked' }
    $text = Invoke-ScopedCli -CliArguments @('migration', 'list', $targetFlag)
    if ($text -notmatch 'Local\s*\|\s*Remote\s*\|') {
        throw 'Unrecognized migration history output; raw output withheld.'
    }
    $files = @(); $applied = @()
    foreach ($line in ($text -split "`n")) {
        if ($line -match '^\s*(\d{14})?\s*\|\s*(\d{14})?\s*\|') {
            if ($matches[1]) { $files += $matches[1] }
            if ($matches[2]) { $applied += $matches[2] }
        }
    }
    return @{ files = @($files | Sort-Object -Unique); applied = @($applied | Sort-Object -Unique) }
}

$oldToken = $env:SUPABASE_ACCESS_TOKEN
$oldPassword = $env:SUPABASE_DB_PASSWORD
try {
    if ($Environment -eq 'hosted') {
        $credentialFile = Join-Path $projectRoot '.env.cli'
        if (Test-Path -LiteralPath $credentialFile) {
            foreach ($line in Get-Content -LiteralPath $credentialFile) {
                if ($line -match '^\s*(SUPABASE_ACCESS_TOKEN|SUPABASE_DB_PASSWORD)\s*=\s*(.*?)\s*$') {
                    $name = $matches[1]
                    $value = $matches[2].Trim().Trim('"').Trim("'")
                    if (![Environment]::GetEnvironmentVariable($name, 'Process')) {
                        [Environment]::SetEnvironmentVariable($name, $value, 'Process')
                    }
                }
            }
        }
        if (!$env:SUPABASE_ACCESS_TOKEN -or $env:SUPABASE_ACCESS_TOKEN -notmatch '^sbp_[A-Za-z0-9]+$') {
            throw 'Configure a MeroTask-authorized personal access token in ignored .env.cli or the process environment.'
        }
        try {
            $identity = Invoke-RestMethod -Uri "https://api.supabase.com/v1/projects/$expectedRef" -Headers @{
                Authorization = 'Bearer ' + $env:SUPABASE_ACCESS_TOKEN
            } -TimeoutSec 20
        } catch { throw 'Hosted project identity verification failed; check token permissions. Response withheld.' }
        if ($identity.id -ne $expectedRef -or $identity.name -ne 'merotask' -or $identity.status -ne 'ACTIVE_HEALTHY') {
            throw 'Hosted project identity mismatch or project not healthy.'
        }
        if ($Action -eq 'Link') {
            $null = Invoke-ScopedCli -CliArguments @('link', '--project-ref', $expectedRef, '--yes')
        }
        $refPath = Join-Path $projectRoot 'supabase/.temp/project-ref'
        if (!(Test-Path -LiteralPath $refPath) -or [IO.File]::ReadAllText($refPath).Trim() -ne $expectedRef) {
            throw 'Repository is not linked to the exact hosted MeroTask project. Run hosted Link first.'
        }
        Write-Output "Hosted identity verified: merotask / $expectedRef."
    } else {
        if ($Action -in @('Link', 'Compare')) { throw 'Link and Compare require explicit hosted selection.' }
        $container = docker inspect --format '{{index .Config.Labels "com.supabase.cli.project"}}|{{.State.Status}}' supabase_db_merotask-local 2>$null
        if ($LASTEXITCODE -ne 0 -or $container -ne 'merotask-local|running') {
            throw 'Expected the running merotask-local database container.'
        }
        Write-Output 'Local identity verified: merotask-local.'
    }

    $targetFlag = if ($Environment -eq 'local') { '--local' } else { '--linked' }
    switch ($Action) {
        'History' {
            $history = Get-MigrationHistory $Environment
            Write-Output "$Environment history: $($history.files.Count) migration files; $($history.applied.Count) applied versions."
            foreach ($version in $history.applied) { Write-Output "Applied: $version" }
        }
        'Compare' {
            $localHistory = Get-MigrationHistory 'local'
            $hostedHistory = Get-MigrationHistory 'hosted'
            if (($localHistory.files -join ',') -ne ($hostedHistory.files -join ',') -or
                ($localHistory.applied -join ',') -ne ($hostedHistory.applied -join ',')) {
                throw 'Local/hosted migration histories differ. Review pending migrations and drift; do not repair history automatically.'
            }
            Write-Output "Migration histories match: $($localHistory.applied.Count) applied versions."
        }
        'Preview' {
            $null = Invoke-ScopedCli -CliArguments @('db', 'push', $targetFlag, '--dry-run', '--skip-vault')
            Write-Output "$Environment migration dry-run succeeded; no migrations applied."
        }
        'Diff' {
            $destination = if ($Environment -eq 'local') { 'local' } else { 'linked' }
            $artifact = Join-Path $projectRoot "supabase/.temp/schema-diff-$Environment.sql"
            # No -f: this is a private review artifact, never an automatically created migration.
            $null = Invoke-ScopedCli -CliArguments @('db', 'diff', '--from', 'migrations', '--to', $destination, '--schema', 'public', '--output', $artifact)
            Write-Output "$Environment schema diff saved under ignored supabase/.temp/schema-diff-$Environment.sql; review only, nothing applied."
        }
        'Advisors' {
            $result = Invoke-ScopedCli -CliArguments @('db', 'advisors', $targetFlag, '--type', 'all', '--level', 'info', '--fail-on', 'none', '--output', 'json')
            $artifact = Join-Path $projectRoot "supabase/.temp/advisors-$Environment.txt"
            [IO.File]::WriteAllText($artifact, $result, [Text.UTF8Encoding]::new($false))
            Write-Output "$Environment advisor report saved under ignored supabase/.temp/advisors-$Environment.txt; no remediation performed."
        }
    }
} finally {
    $env:SUPABASE_ACCESS_TOKEN = $oldToken
    $env:SUPABASE_DB_PASSWORD = $oldPassword
}
