#requires -Version 7.0
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$oldMode = $env:MEROTASK_ENV; $oldApp = $env:APP_ENV
$server = $null
function Assert-Auth($condition, $message) { if (!$condition) { throw $message } }
try {
    $env:MEROTASK_ENV = 'local'; $env:APP_ENV = 'development'
    $server = Start-Process (Get-Command php).Source -ArgumentList @('-S','127.0.0.1:59431','-t','public') -WorkingDirectory $root -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root/.runtime/auth-http.stdout.log" -RedirectStandardError "$root/.runtime/auth-http.stderr.log"
    $base = 'http://127.0.0.1:59431'
    for ($i=0; $i -lt 40; $i++) {
        try { $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -SessionVariable browser; break } catch { Start-Sleep -Milliseconds 100 }
    }
    Assert-Auth ($null -ne $csrf) 'Test server unavailable.'
    $email = 'workflow-' + [guid]::NewGuid().ToString('N') + '@example.com'
    $password = [guid]::NewGuid().ToString('N') + '!Aa9'
    $headers = @{ 'X-CSRF-Token' = $csrf.data.token }
    $body = @{email=$email; password=$password; password_confirmation=$password; full_name='Workflow Test'} | ConvertTo-Json
    $reject = Invoke-WebRequest "$base/api.php?route=auth/register" -Method Post -ContentType application/json -Body $body -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($reject.StatusCode -eq 403) 'Registration accepted without CSRF.'
    $created = Invoke-RestMethod "$base/api.php?route=auth/register" -Method Post -ContentType application/json -Body $body -Headers $headers -WebSession $browser
    Assert-Auth ($created.data.authenticated -eq $true) 'Local registration failed.'
    Assert-Auth ($created | ConvertTo-Json -Depth 8) 'Missing response.'
    Assert-Auth (($created | ConvertTo-Json -Depth 8) -notmatch 'access_token|refresh_token|sb_publishable') 'Response leaked credentials.'
    $page = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser
    Assert-Auth ($page.Content -match 'Workflow Test') 'Verified account page failed.'
    $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $browser
    $headers['X-CSRF-Token'] = $csrf.data.token
    $out = Invoke-RestMethod "$base/api.php?route=auth/logout" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    Assert-Auth ($out.success -and $out.data.remote_revoked) 'Logout failed.'
    $blocked = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser -MaximumRedirection 0 -SkipHttpErrorCheck -ErrorAction SilentlyContinue
    Assert-Auth ($blocked.StatusCode -eq 302) 'Signed-out dashboard remained accessible.'
    $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $browser
    $headers['X-CSRF-Token'] = $csrf.data.token
    $badBody = @{email=$email;password='wrong-password'} | ConvertTo-Json
    $bad = Invoke-WebRequest "$base/api.php?route=auth/login" -Method Post -ContentType application/json -Body $badBody -Headers $headers -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($bad.StatusCode -eq 422) 'Invalid password accepted.'
    $login = Invoke-RestMethod "$base/api.php?route=auth/login" -Method Post -ContentType application/json -Body $body -Headers $headers -WebSession $browser
    Assert-Auth ($login.data.authenticated) 'Password login failed.'
    $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $browser
    $headers['X-CSRF-Token'] = $csrf.data.token
    $null = Invoke-RestMethod "$base/api.php?route=auth/logout" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    'Auth workflow passed: registration, verified page, logout, signed-out denial, invalid password, login, CSRF rejection and response privacy. Local disposable Auth account retained; no application data created.'
} finally {
    if ($server -and !$server.HasExited) { Stop-Process -Id $server.Id; $server.WaitForExit() }
    $env:MEROTASK_ENV=$oldMode; $env:APP_ENV=$oldApp
}
