param(
    [ValidateSet('Start', 'Stop', 'Status', 'MigrationList', 'MigrationNew', 'MigrationPreview', 'MigrationUp')]
    [string]$Action = 'Status',
    [string]$Name
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$configPath = Join-Path $projectRoot 'supabase/config.toml'
$cliPath = Join-Path $projectRoot 'supabase/.tools/supabase.exe'
if ($env:MEROTASK_SUPABASE_CLI) {
    $cliPath = $env:MEROTASK_SUPABASE_CLI
}
if (!(Test-Path -LiteralPath $cliPath -PathType Leaf)) {
    throw 'Supabase CLI missing. See docs/local-supabase.md for the pinned CLI setup.'
}
if (!(Test-Path -LiteralPath $configPath) -or
    !([IO.File]::ReadAllText($configPath) -match '(?m)^project_id\s*=\s*"merotask-local"\s*$')) {
    throw 'Expected the isolated merotask-local configuration.'
}

$versionOutput = & $cliPath --version 2>&1
if ($LASTEXITCODE -ne 0 -or (($versionOutput | ForEach-Object { [string]$_ }) -join '').Trim() -ne '2.122.0') {
    throw 'This setup requires Supabase CLI 2.122.0. Review version-specific commands before upgrading.'
}

$commandArgs = @(switch ($Action) {
    'Start' { @('start') }
    'Stop' { @('stop', '--project-id', 'merotask-local') }
    'Status' { @('status', '--output', 'json') }
    'MigrationList' { @('migration', 'list', '--local') }
    'MigrationNew' {
        if ($Name -notmatch '^[a-z][a-z0-9_]{0,79}$') {
            throw 'Supply -Name using lowercase letters, digits and underscores (max 80 characters).'
        }
        @('migration', 'new', $Name)
    }
    'MigrationPreview' { @('db', 'push', '--local', '--dry-run', '--skip-vault') }
    'MigrationUp' { @('migration', 'up', '--local') }
})

# Native CLI status/start output includes credentials. Capture all output in memory,
# never echo it or write it to logs; report only a fixed outcome and safe status URLs.
$nativePreference = Get-Variable PSNativeCommandUseErrorActionPreference -ErrorAction SilentlyContinue
try {
    $PSNativeCommandUseErrorActionPreference = $false
    $ErrorActionPreference = 'Continue'
    $captured = & $cliPath @commandArgs --workdir $projectRoot 2>&1
    $exitCode = $LASTEXITCODE
} finally {
    $ErrorActionPreference = 'Stop'
    if ($nativePreference) {
        $PSNativeCommandUseErrorActionPreference = $nativePreference.Value
    }
}
if ($exitCode -ne 0) {
    throw "Local Supabase $Action failed (exit $exitCode). Raw output withheld because it may contain credentials. Inspect Docker health and port availability."
}

if ($Action -in @('Start', 'Status')) {
    $containerIds = @(docker ps -aq --filter 'label=com.supabase.cli.project=merotask-local' 2>$null)
    if ($LASTEXITCODE -ne 0 -or $containerIds.Count -eq 0) {
        throw 'No merotask-local containers found.'
    }
    $states = @(docker inspect --format '{{.State.Status}}|{{if .State.Health}}{{.State.Health.Status}}{{end}}' @containerIds 2>$null)
    if ($LASTEXITCODE -ne 0) {
        throw 'Could not inspect local container health.'
    }
    foreach ($state in $states) {
        if ([string]$state -notmatch '^running\|(healthy)?$') {
            throw 'A merotask-local container is not ready. Inspect project-scoped container health.'
        }
    }
}

Write-Output "merotask-local: $Action succeeded."
if ($Action -eq 'Status') {
    $text = ($captured | ForEach-Object { [string]$_ }) -join "`n"
    # Some CLI releases emit service warnings before JSON. Only parse the JSON object.
    $start = $text.IndexOf('{')
    $end = $text.LastIndexOf('}')
    if ($start -lt 0 -or $end -lt $start) {
        throw 'Local status returned no JSON object; raw output withheld.'
    }
    try {
        $status = $text.Substring($start, $end - $start + 1) | ConvertFrom-Json
    } catch {
        throw 'Local status returned invalid JSON; raw output withheld.'
    }
    foreach ($field in @('API_URL', 'REST_URL', 'GRAPHQL_URL', 'STUDIO_URL', 'INBUCKET_URL', 'MAILPIT_URL', 'MCP_URL')) {
        $value = $status.$field
        $uri = $null
        if ($value -and [Uri]::TryCreate([string]$value, [UriKind]::Absolute, [ref]$uri) -and
            $uri.Host -eq '127.0.0.1' -and $uri.Scheme -eq 'http' -and
            $uri.UserInfo -eq '' -and $uri.Query -eq '' -and $uri.Fragment -eq '') {
            Write-Output "${field}: $value"
        }
    }
}
