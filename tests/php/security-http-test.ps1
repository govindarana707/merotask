#requires -Version 7.0
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$port = 59430
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, $port)
try { $listener.Start() } finally { $listener.Stop() }
$runtime = Join-Path $projectRoot '.runtime'
New-Item -ItemType Directory -Path $runtime -Force | Out-Null
$oldMode = $env:MEROTASK_ENV; $oldApp = $env:APP_ENV
$server = $null

function Assert-Http([bool]$Condition, [string]$Message) {
    if (!$Condition) { throw $Message }
}
function Start-TestServer([string]$Mode, [string]$AppEnvironment) {
    $env:MEROTASK_ENV = $Mode; $env:APP_ENV = $AppEnvironment
    $process = Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S', "127.0.0.1:$port", '-t', 'public') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime "security-http-$Mode.stdout.log") -RedirectStandardError (Join-Path $runtime "security-http-$Mode.stderr.log")
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        if ($process.HasExited) { throw 'HTTP test server exited.' }
        $connection = [Net.Sockets.TcpClient]::new()
        try { $connection.Connect('127.0.0.1', $port); return $process } catch { Start-Sleep -Milliseconds 100 } finally { $connection.Dispose() }
    }
    Stop-Process -Id $process.Id
    throw 'HTTP test server did not become ready.'
}

try {
    $server = Start-TestServer 'local' 'development'
    $url = "http://127.0.0.1:$port/api.php"
    $response = Invoke-WebRequest -Uri "$url`?route=csrf" -Headers @{ Cookie = 'MEROTASK_LOCAL_SESSION=attackerfixedsessionid0123456789' }
    $cookie = $response.Headers['Set-Cookie'] -join ';'
    Assert-Http ($cookie -match 'HttpOnly' -and $cookie -match 'SameSite=Lax' -and $cookie -notmatch '(?i);\s*secure\b') 'Local cookie flags failed.'
    Assert-Http ($cookie -notmatch 'attackerfixedsessionid') 'Strict session mode adopted an attacker-selected ID.'
    Assert-Http (($response.Headers['Cache-Control'] -join '') -match 'no-store') 'Sensitive response can be cached.'
    $first = (Invoke-WebRequest -Uri "$url`?route=csrf" -SessionVariable browser).Content | ConvertFrom-Json
    $second = (Invoke-WebRequest -Uri "$url`?route=csrf" -WebSession $browser).Content | ConvertFrom-Json
    Assert-Http ($first.data.token -match '^[a-f0-9]{64}$' -and $first.data.token -eq $second.data.token) 'Cookie-bound CSRF reuse failed.'
    $bad = Invoke-WebRequest -Uri "$url`?route=csrf" -Method Post -ContentType application/json -Body '{invalid' -SkipHttpErrorCheck
    Assert-Http ($bad.StatusCode -eq 400 -and ($bad.Content | ConvertFrom-Json).code -eq 'INVALID_JSON') 'Malformed JSON response contract failed.'
    $missing = Invoke-WebRequest -Uri "$url`?route=missing" -SkipHttpErrorCheck
    Assert-Http ($missing.StatusCode -eq 404 -and ($missing.Content | ConvertFrom-Json).code -eq 'API_NOT_FOUND') 'Unknown-route contract failed.'
    foreach ($page in @('home', 'login', 'register')) {
        Assert-Http ((Invoke-WebRequest -Uri "http://127.0.0.1:$port/index.php?page=$page").StatusCode -eq 200) 'Static preview changed.'
    }
    $protected = Invoke-WebRequest -Uri "http://127.0.0.1:$port/index.php?page=dashboard" -MaximumRedirection 0 -SkipHttpErrorCheck -ErrorAction SilentlyContinue
    Assert-Http ($protected.StatusCode -eq 302) 'Signed-out application page was not protected.'
    Stop-Process -Id $server.Id; $server.WaitForExit(); $server = $null
    $server = Start-TestServer 'hosted' 'production'
    $blocked = Invoke-WebRequest -Uri "$url`?route=csrf" -Headers @{ 'X-Forwarded-Proto' = 'https' } -SkipHttpErrorCheck
    Assert-Http ($blocked.StatusCode -eq 403 -and ($blocked.Content | ConvertFrom-Json).code -eq 'HTTPS_REQUIRED') 'Production HTTP or untrusted proxy header bypassed HTTPS enforcement.'
    'HTTP security tests passed (cookie flags, fixation rejection, CSRF binding, JSON errors, HTTPS enforcement, static previews).'
} finally {
    if ($server -and !$server.HasExited) { Stop-Process -Id $server.Id; $server.WaitForExit() }
    $env:MEROTASK_ENV = $oldMode; $env:APP_ENV = $oldApp
}
