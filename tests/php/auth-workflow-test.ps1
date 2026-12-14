#requires -Version 7.0
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$oldMode = $env:MEROTASK_ENV; $oldApp = $env:APP_ENV
$server = $null
function Assert-Auth($condition, $message) { if (!$condition) { throw $message } }
try {
    $env:MEROTASK_ENV = 'local'; $env:APP_ENV = 'development'
    $server = Start-Process (Get-Command php).Source -ArgumentList @('-d','upload_max_filesize=5M','-d','post_max_size=8M','-S','127.0.0.1:59431','-t','public') -WorkingDirectory $root -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root/.runtime/auth-http.stdout.log" -RedirectStandardError "$root/.runtime/auth-http.stderr.log"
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
    $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $browser
    $headers['X-CSRF-Token'] = $csrf.data.token
    $category = Invoke-RestMethod "$base/api.php?route=categories/save" -Method Post -ContentType application/json -Body '{"name":"Workflow Category","icon":"book-open"}' -Headers $headers -WebSession $browser
    $categoryId = $category.data.categories[0].id
    Assert-Auth ($categoryId -match '^[a-f0-9-]{36}$') 'Category create failed.'
    $categoryBody = @{id=$categoryId;name='Workflow Renamed';icon='sprout'} | ConvertTo-Json
    $updated = Invoke-RestMethod "$base/api.php?route=categories/save" -Method Post -ContentType application/json -Body $categoryBody -Headers $headers -WebSession $browser
    Assert-Auth ($updated.data.categories[0].name -eq 'Workflow Renamed') 'Category update failed.'
    $today = [TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTimeOffset]::UtcNow,'Asia/Kathmandu').ToString('yyyy-MM-dd')
    $taskBody = @{title='CRUD Workflow';description='Saved description';due_date=$today;priority='high';completion_reward=10;failure_penalty=3;category='Workflow Renamed';user_id='00000000-0000-4000-8000-000000000001'}
    $saved = Invoke-RestMethod "$base/api.php?route=tasks/save" -Method Post -ContentType application/json -Body ($taskBody|ConvertTo-Json) -Headers $headers -WebSession $browser
    $savedTask = $saved.data.tasks | Where-Object title -eq 'CRUD Workflow'
    Assert-Auth ($savedTask.id -match '^[a-f0-9-]{36}$' -and $savedTask.priority -eq 'high') 'Task create failed.'
    $taskBody.id=$savedTask.id; $taskBody.revision=$savedTask.revision; $taskBody.title='CRUD Edited'
    $saved = Invoke-RestMethod "$base/api.php?route=tasks/save" -Method Post -ContentType application/json -Body ($taskBody|ConvertTo-Json) -Headers $headers -WebSession $browser
    $savedTask = $saved.data.tasks | Where-Object id -eq $taskBody.id
    Assert-Auth ($savedTask.title -eq 'CRUD Edited') 'Task edit failed.'
    $stale = Invoke-WebRequest "$base/api.php?route=tasks/save" -Method Post -ContentType application/json -Body ($taskBody|ConvertTo-Json) -Headers $headers -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($stale.StatusCode -eq 409) 'Stale task update accepted.'
    foreach ($status in @('in_progress','completed','pending','completed','pending')) {
        $statusBody=@{id=$savedTask.id;revision=$savedTask.revision;status=$status}|ConvertTo-Json
        $changed=Invoke-RestMethod "$base/api.php?route=tasks/status" -Method Post -ContentType application/json -Body $statusBody -Headers $headers -WebSession $browser
        $savedTask=$changed.data.tasks | Where-Object id -eq $savedTask.id
        Assert-Auth ($savedTask.status -eq $status) 'Task status transition failed.'
    }
    $points=Invoke-RestMethod "$base/api.php?route=loyalty/sync" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    Assert-Auth ($points.data.balance -eq 10 -and $points.data.earned -eq 10) 'Reward duplicated or missing.'
    $lateBody=@{title='Late Workflow';due_date=([datetime]$today).AddDays(-1).ToString('yyyy-MM-dd');completion_reward=50;failure_penalty=13}|ConvertTo-Json
    $late=Invoke-RestMethod "$base/api.php?route=tasks/save" -Method Post -ContentType application/json -Body $lateBody -Headers $headers -WebSession $browser
    $lateTask=$late.data.tasks|Where-Object title -eq 'Late Workflow'
    foreach($attempt in 1..2){$points=Invoke-RestMethod "$base/api.php?route=loyalty/sync" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser}
    Assert-Auth ($points.data.balance -eq -3 -and $points.data.deducted -eq 13) 'Overdue penalty duplicated or negative balance blocked.'
    $late=Invoke-RestMethod "$base/api.php?route=tasks/status" -Method Post -ContentType application/json -Body (@{id=$lateTask.id;revision=$lateTask.revision;status='completed'}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $lateTask=$late.data.tasks|Where-Object id -eq $lateTask.id
    $null=Invoke-RestMethod "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$lateTask.id;revision=$lateTask.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $points=Invoke-RestMethod "$base/api.php?route=loyalty/sync" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    Assert-Auth ($points.data.balance -eq -3 -and $points.data.earned -eq 10) 'Late completion rewarded or deleted task reversed points.'
    $tasksPage=Invoke-WebRequest "$base/index.php?page=tasks" -WebSession $browser
    Assert-Auth ($tasksPage.Content -match 'CRUD Edited' -and $tasksPage.Content -notmatch 'Fatal error') 'Saved Tasks page failed.'
    $otherCsrf = Invoke-RestMethod "$base/api.php?route=csrf" -SessionVariable otherBrowser
    $otherHeaders = @{'X-CSRF-Token'=$otherCsrf.data.token}
    $otherBody = @{email=('workflow-'+[guid]::NewGuid().ToString('N')+'@example.com'); password=$password;password_confirmation=$password;full_name='Isolation Test'} | ConvertTo-Json
    $null = Invoke-RestMethod "$base/api.php?route=auth/register" -Method Post -ContentType application/json -Body $otherBody -Headers $otherHeaders -WebSession $otherBrowser
    $otherCsrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $otherBrowser
    $otherHeaders['X-CSRF-Token']=$otherCsrf.data.token
    $otherPoints=Invoke-RestMethod "$base/api.php?route=loyalty/sync" -Method Post -ContentType application/json -Body '{}' -Headers $otherHeaders -WebSession $otherBrowser
    Assert-Auth ($otherPoints.data.balance -eq 0 -and $otherPoints.data.count -eq 0) 'Cross-user loyalty exposure.'
    $isolated = Invoke-RestMethod "$base/api.php?route=categories/list" -WebSession $otherBrowser
    Assert-Auth ($isolated.data.categories.Count -eq 0) 'Cross-user categories exposed.'
    $crossDelete = Invoke-WebRequest "$base/api.php?route=categories/delete" -Method Post -ContentType application/json -Body (@{id=$categoryId}|ConvertTo-Json) -Headers $otherHeaders -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($crossDelete.StatusCode -eq 404) 'Cross-user category delete accepted.'
    $otherTasks=Invoke-RestMethod "$base/api.php?route=tasks/list" -WebSession $otherBrowser
    Assert-Auth ($otherTasks.data.tasks.Count -eq 0) 'Cross-user task read exposed data.'
    $crossTask=Invoke-WebRequest "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$savedTask.id;revision=$savedTask.revision}|ConvertTo-Json) -Headers $otherHeaders -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($crossTask.StatusCode -eq 404) 'Cross-user task deletion accepted.'
    $removed=Invoke-RestMethod "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$savedTask.id;revision=$savedTask.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    Assert-Auth ($removed.data.tasks.Count -eq 0) 'Task deletion failed.'
    $fund=Invoke-RestMethod "$base/api.php?route=tasks/save" -Method Post -ContentType application/json -Body (@{title='Shop Funding';due_date=$today;completion_reward=40}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $fundTask=$fund.data.tasks[0]
    $fund=Invoke-RestMethod "$base/api.php?route=tasks/status" -Method Post -ContentType application/json -Body (@{id=$fundTask.id;revision=$fundTask.revision;status='completed'}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $fundTask=$fund.data.tasks[0]
    $null=Invoke-RestMethod "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$fundTask.id;revision=$fundTask.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    & php -r '$img=imagecreatetruecolor(2,2);imagepng($img,".runtime/reward-test.png");imagedestroy($img);'
    & php -r '$img=imagecreatetruecolor(3,2);$color=imagecolorallocate($img,30,120,60);imagefill($img,0,0,$color);imagepng($img,".runtime/reward-replacement.png");imagedestroy($img);'
    [IO.File]::WriteAllText("$root/.runtime/reward-invalid.svg",'<svg xmlns="http://www.w3.org/2000/svg"></svg>')
    $invalidImage=Invoke-WebRequest "$base/api.php?route=shop/save" -Method Post -Form @{name='Bad Image';price='10';category='Other';image=Get-Item "$root/.runtime/reward-invalid.svg"} -Headers $headers -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($invalidImage.StatusCode -eq 422) 'SVG image accepted.'
    $reward=Invoke-RestMethod "$base/api.php?route=shop/save" -Method Post -Form @{name='Windcheater Jacket';price='10';category='Other'} -Headers $headers -WebSession $browser
    $rewardId=$reward.data.id
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    $rewardRow=$inventory.data.rewards|Where-Object id -eq $rewardId
    Assert-Auth ($null -eq $rewardRow.image_key -and $rewardRow.image_url -eq '') 'An image-free reward unexpectedly has an image key or URL.'
    $shopPage=Invoke-WebRequest "$base/index.php?page=shop" -WebSession $browser
    Assert-Auth ($shopPage.Content -match 'No image for Windcheater Jacket') 'An image-free reward did not render the no-image placeholder.'

    $reward=Invoke-RestMethod "$base/api.php?route=shop/save" -Method Post -Form @{reward_id=$rewardId;revision=$rewardRow.revision;name='Windcheater Jacket';price='10';category='Other';image=Get-Item "$root/.runtime/reward-test.png"} -Headers $headers -WebSession $browser
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    $rewardRow=$inventory.data.rewards|Where-Object id -eq $rewardId;$imageUrl=$rewardRow.image_url;$firstImageKey=$rewardRow.image_key
    Assert-Auth ($null -ne $firstImageKey -and $imageUrl -match 'image\.php\?image=') 'Uploaded image key or private URL was not persisted.'
    $shopPage=Invoke-WebRequest "$base/index.php?page=shop" -WebSession $browser
    Assert-Auth ($shopPage.Content -match [regex]::Escape("src=`"$imageUrl`"") -and $shopPage.Content -notmatch 'No image for Windcheater Jacket') 'Saved image was not rendered on the Shop page.'
    $imageResponse=Invoke-WebRequest "$base$imageUrl" -WebSession $browser
    Assert-Auth ($imageResponse.StatusCode -eq 200 -and $imageResponse.Headers['Content-Type'] -eq 'image/webp') 'Authenticated image read failed.'

    $preserved=Invoke-RestMethod "$base/api.php?route=shop/save" -Method Post -ContentType application/json -Body (@{id=$rewardId;revision=$rewardRow.revision;name='Windcheater Jacket';price=10;category='Other'}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    $rewardRow=$inventory.data.rewards|Where-Object id -eq $rewardId
    Assert-Auth ($rewardRow.image_key -eq $firstImageKey -and $rewardRow.image_url -eq $imageUrl) 'Editing without a new file did not preserve the existing image.'

    $replacement=Invoke-RestMethod "$base/api.php?route=shop/save" -Method Post -Form @{reward_id=$rewardId;revision=$rewardRow.revision;name='Windcheater Jacket';price='10';category='Other';image=Get-Item "$root/.runtime/reward-replacement.png"} -Headers $headers -WebSession $browser
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    $rewardRow=$inventory.data.rewards|Where-Object id -eq $rewardId;$imageUrl=$rewardRow.image_url
    Assert-Auth ($null -ne $rewardRow.image_key -and $rewardRow.image_key -ne $firstImageKey -and $imageUrl -ne '') 'Replacement image was not persisted.'
    $shopPage=Invoke-WebRequest "$base/index.php?page=shop" -WebSession $browser
    Assert-Auth ($shopPage.Content -match [regex]::Escape("src=`"$imageUrl`"")) 'Replacement image URL was not rendered after edit.'
    $replacementImage=Invoke-WebRequest "$base$imageUrl" -WebSession $browser
    Assert-Auth ($replacementImage.StatusCode -eq 200 -and $replacementImage.Headers['Content-Type'] -eq 'image/webp') 'Replacement image could not be retrieved.'
    $otherImage=Invoke-WebRequest "$base$imageUrl" -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($otherImage.StatusCode -eq 404) 'Cross-user reward image exposed.'
    $requestId=[guid]::NewGuid().ToString()
    $redeemBody=@{id=$rewardId;price=10;revision=$rewardRow.revision;request_id=$requestId}|ConvertTo-Json
    $redemption=Invoke-RestMethod "$base/api.php?route=shop/redeem" -Method Post -ContentType application/json -Body $redeemBody -Headers $headers -WebSession $browser
    $retry=Invoke-RestMethod "$base/api.php?route=shop/redeem" -Method Post -ContentType application/json -Body $redeemBody -Headers $headers -WebSession $browser
    Assert-Auth ($redemption.data.id -eq $retry.data.id -and $retry.data.balance -eq 27) 'Redemption idempotency or deduction failed.'
    $used=Invoke-RestMethod "$base/api.php?route=shop/use" -Method Post -ContentType application/json -Body (@{id=$redemption.data.id}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    Assert-Auth ($inventory.data.redemptions[0].usage_status -eq 'used' -and $null -ne $inventory.data.redemptions[0].used_at) 'Reward usage failed.'
    $editReward=Invoke-RestMethod "$base/api.php?route=shop/save" -Method Post -ContentType application/json -Body (@{id=$rewardId;revision=$rewardRow.revision;name='Edited Reward';price=100;category='Other';remove_image='1'}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $inventory=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $browser
    $rewardRow=$inventory.data.rewards[0]
    Assert-Auth ($inventory.data.redemptions[0].reward_name -eq 'Windcheater Jacket' -and $inventory.data.redemptions[0].image_url -eq $imageUrl) 'Redemption snapshot was modified.'
    $retainedImage=Invoke-WebRequest "$base$imageUrl" -WebSession $browser
    Assert-Auth ($retainedImage.StatusCode -eq 200) 'Referenced redemption image was removed.'
    $insufficient=Invoke-WebRequest "$base/api.php?route=shop/redeem" -Method Post -ContentType application/json -Body (@{id=$rewardId;price=100;revision=$rewardRow.revision;request_id=[guid]::NewGuid().ToString()}|ConvertTo-Json) -Headers $headers -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($insufficient.StatusCode -eq 409) 'Insufficient-balance redemption accepted.'
    $otherShop=Invoke-RestMethod "$base/api.php?route=shop/list" -WebSession $otherBrowser
    Assert-Auth ($otherShop.data.rewards.Count -eq 0 -and $otherShop.data.redemptions.Count -eq 0) 'Cross-user shop data exposed.'
    $null=Invoke-RestMethod "$base/api.php?route=shop/archive" -Method Post -ContentType application/json -Body (@{id=$rewardId;revision=$rewardRow.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $settingsSql="insert into public.user_settings(user_id,timezone) select id,'UTC' from auth.users where email='$email';"
    $settingsOutput=$settingsSql|docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1 -q 2>&1
    Assert-Auth ($LASTEXITCODE -eq 0) 'Test timezone configuration failed.'
    $utcToday=[DateTime]::UtcNow.ToString('yyyy-MM-dd')
    $routineBody=@{name='Catch-up Routine';frequency='daily';startDate=([datetime]$utcToday).AddDays(-2).ToString('yyyy-MM-dd');active=$true;category='Workflow Renamed';completionReward=2;failurePenalty=1;dueTime='09:00'}
    $routineResult=Invoke-RestMethod "$base/api.php?route=recurring/save" -Method Post -ContentType application/json -Body ($routineBody|ConvertTo-Json) -Headers $headers -WebSession $browser
    $routine=$routineResult.data.routines[0]
    Assert-Auth ($routine.generated_count -eq 3) 'Missed routine occurrences not generated.'
    foreach($attempt in 1..2){$sync=Invoke-RestMethod "$base/api.php?route=recurring/sync" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser;Assert-Auth ($sync.data.generated -eq 0) 'Repeated routine generation duplicated tasks.'}
    $occurrences=Invoke-RestMethod "$base/api.php?route=tasks/list" -WebSession $browser
    Assert-Auth ($occurrences.data.tasks.Count -eq 3 -and @($occurrences.data.tasks|Where-Object due_timezone -ne 'UTC').Count -eq 0) 'Routine timezone or task count failed.'
    $first=$occurrences.data.tasks|Sort-Object due_date|Select-Object -First 1
    Assert-Auth ($first.scheduled_date -eq $routineBody.startDate -and $first.due_date -eq $routineBody.startDate -and ([datetimeoffset]$first.due_at).UtcDateTime.Hour -eq 9) 'Original scheduled date/time was lost.'
    $otherRoutines=Invoke-RestMethod "$base/api.php?route=recurring/list" -WebSession $otherBrowser
    Assert-Auth ($otherRoutines.data.routines.Count -eq 0) 'Cross-user routine read exposed data.'
    $crossRoutine=Invoke-WebRequest "$base/api.php?route=recurring/delete" -Method Post -ContentType application/json -Body (@{id=$routine.id;revision=$routine.revision}|ConvertTo-Json) -Headers $otherHeaders -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($crossRoutine.StatusCode -eq 404) 'Cross-user routine mutation accepted.'
    $paused=Invoke-RestMethod "$base/api.php?route=recurring/toggle" -Method Post -ContentType application/json -Body (@{id=$routine.id;revision=$routine.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $routine=$paused.data.routines[0]
    $pauseSql="update public.routines set cursor_date=date '$utcToday'-10 where id='$($routine.id)';"
    $pauseOutput=$pauseSql|docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1 -q 2>&1
    Assert-Auth ($LASTEXITCODE -eq 0) 'Paused cursor fixture failed.'
    $resumed=Invoke-RestMethod "$base/api.php?route=recurring/toggle" -Method Post -ContentType application/json -Body (@{id=$routine.id;revision=$routine.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $routine=$resumed.data.routines[0]
    Assert-Auth ($routine.active -and $routine.generated_count -eq 3) 'Resume generated paused occurrences.'
    $routineBody.id=$routine.id;$routineBody.revision=$routine.revision;$routineBody.name='Future Routine Name'
    $editedRoutine=Invoke-RestMethod "$base/api.php?route=recurring/save" -Method Post -ContentType application/json -Body ($routineBody|ConvertTo-Json) -Headers $headers -WebSession $browser
    $routine=$editedRoutine.data.routines[0]
    $null=Invoke-RestMethod "$base/api.php?route=recurring/delete" -Method Post -ContentType application/json -Body (@{id=$routine.id;revision=$routine.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    $occurrences=Invoke-RestMethod "$base/api.php?route=tasks/list" -WebSession $browser
    Assert-Auth ($occurrences.data.tasks.Count -eq 3 -and @($occurrences.data.tasks|Where-Object title -ne 'Catch-up Routine').Count -eq 0) 'Routine edit/delete changed historical tasks.'
    $routinePoints=Invoke-RestMethod "$base/api.php?route=loyalty/sync" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    $expectedPenalty=if([DateTime]::UtcNow.Hour -ge 9){3}else{2}
    Assert-Auth ($routinePoints.data.balance -eq (27-$expectedPenalty)) 'Generated occurrence loyalty penalties failed.'
    foreach($occurrence in $occurrences.data.tasks){$null=Invoke-RestMethod "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$occurrence.id;revision=$occurrence.revision}|ConvertTo-Json) -Headers $headers -WebSession $browser}
    $today = [TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTimeOffset]::UtcNow,'Asia/Kathmandu').ToString('yyyy-MM-dd')
    $fixtureSql = "select set_config('request.jwt.claim.sub',(select id::text from auth.users where email='$email'),false); insert into public.tasks(user_id,title,due_date,status,category_id) select id,'Workflow Today','$today','pending','$categoryId' from auth.users where email='$email'; insert into public.tasks(user_id,title,due_date,status) select id,'Workflow Overdue',date '$today' - 1,'pending' from auth.users where email='$email';"
    $seedOutput = $fixtureSql | docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1 -q 2>&1
    Assert-Auth ($LASTEXITCODE -eq 0) 'Local dashboard fixture failed.'
    Assert-Auth ($created | ConvertTo-Json -Depth 8) 'Missing response.'
    Assert-Auth (($created | ConvertTo-Json -Depth 8) -notmatch 'access_token|refresh_token|sb_publishable') 'Response leaked credentials.'
    $page = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser
    Assert-Auth ($page.Content -match 'Workflow Test') 'Verified account page failed.'
    Assert-Auth ($page.Content -match 'id="dashboard-data" aria-busy="true"' -and $page.Content -notmatch 'Workflow Today|Workflow Overdue|>0 LP') 'Dashboard did not render a data-neutral loading shell.'
    $dashboardData = Invoke-RestMethod "$base/api.php?route=dashboard/data" -WebSession $browser
    Assert-Auth ($dashboardData.data.html -match 'Workflow Today' -and $dashboardData.data.html -match 'Workflow Overdue' -and $dashboardData.data.html -match 'Workflow Renamed') 'Dashboard data endpoint did not return owned tasks and categories.'
    $csvPath="$root/.runtime/workflow-import.csv"
    $csvRows=@('Task Name,Description (optional),Category,Due Date,Due Time (optional),Priority,LP Reward,LP Penalty',
        "Workflow Imported,Imported description,Workflow Renamed,$utcToday,,Medium,5,1",
        " workflow imported ,Duplicate name,Workflow Renamed,$utcToday,,Medium,5,1",
        "Invalid Date,,Workflow Renamed,2026-02-30,,Medium,0,0",
        "Formula,,Workflow Renamed,$utcToday,,Medium,=SUM(A1),0")
    [IO.File]::WriteAllText($csvPath,($csvRows -join "`n"))
    $importPreview=Invoke-RestMethod "$base/api.php?route=task-import/preview" -Method Post -Form @{file=Get-Item $csvPath} -Headers $headers -WebSession $browser
    Assert-Auth ($importPreview.data.counts.valid -eq 1 -and $importPreview.data.counts.duplicate -eq 1 -and $importPreview.data.counts.invalid -eq 2) 'Import preview row counts failed.'
    $importBody=@{batch_id=$importPreview.data.batch_id}|ConvertTo-Json
    $crossImport=Invoke-WebRequest "$base/api.php?route=task-import/confirm" -Method Post -ContentType application/json -Body $importBody -Headers $otherHeaders -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($crossImport.StatusCode -eq 422) 'Cross-user batch confirmation accepted.'
    $imported=Invoke-RestMethod "$base/api.php?route=task-import/confirm" -Method Post -ContentType application/json -Body $importBody -Headers $headers -WebSession $browser
    $importRetry=Invoke-RestMethod "$base/api.php?route=task-import/confirm" -Method Post -ContentType application/json -Body $importBody -Headers $headers -WebSession $browser
    Assert-Auth ($imported.data.imported -eq 1 -and $importRetry.data.imported -eq 1) 'Import confirmation or idempotent receipt failed.'
    $savedImports=Invoke-RestMethod "$base/api.php?route=tasks/list" -WebSession $browser
    $importedTask=@($savedImports.data.tasks|Where-Object title -eq 'Workflow Imported')
    Assert-Auth ($importedTask.Count -eq 1 -and $importedTask[0].status -eq 'pending') 'Import duplicated tasks or wrong initial status.'
    $secondPreview=Invoke-RestMethod "$base/api.php?route=task-import/preview" -Method Post -Form @{file=Get-Item $csvPath} -Headers $headers -WebSession $browser
    Assert-Auth ($secondPreview.data.counts.valid -eq 0 -and $secondPreview.data.counts.duplicate -eq 2) 'Existing-task import duplicate detection failed.'
    $null=Invoke-RestMethod "$base/api.php?route=tasks/delete" -Method Post -ContentType application/json -Body (@{id=$importedTask[0].id;revision=$importedTask[0].revision}|ConvertTo-Json) -Headers $headers -WebSession $browser
    foreach($reportType in @('daily','weekly','monthly','loyalty','recurring','custom')) {
        $reportDate=if($reportType -in @('monthly','loyalty','recurring')){$utcToday.Substring(0,7)}else{$utcToday}
        $reportBody=@{type=$reportType;date=$reportDate;start=$utcToday;end=$utcToday;title='Workflow '+$reportType;request_id=[guid]::NewGuid().ToString()}|ConvertTo-Json
        $generated=Invoke-RestMethod "$base/api.php?route=reports/generate" -Method Post -ContentType application/json -Body $reportBody -Headers $headers -WebSession $browser
        $duplicate=Invoke-RestMethod "$base/api.php?route=reports/generate" -Method Post -ContentType application/json -Body $reportBody -Headers $headers -WebSession $browser
        Assert-Auth ($generated.data.report.id -eq $duplicate.data.report.id -and $generated.data.report.snapshot.metrics.Count -gt 0) 'Saved report generation or retry failed.'
        if($reportType -eq 'daily'){Assert-Auth ($generated.data.report.snapshot.metrics[0][1] -eq 1) 'Daily report used fictional task counts.'}
    }
    $reportsPage=Invoke-WebRequest "$base/index.php?page=reports" -WebSession $browser
    Assert-Auth ($reportsPage.Content -match 'Workflow daily' -and $reportsPage.Content -notmatch 'Sample · preview only') 'Saved reports SSR failed.'
    $pdfResponse=Invoke-WebRequest "$base$($generated.data.report.download_url)" -WebSession $browser -OutFile "$root/.runtime/workflow-report.pdf" -PassThru
    $pdfBytes=[IO.File]::ReadAllBytes("$root/.runtime/workflow-report.pdf")
    Assert-Auth ($pdfResponse.StatusCode -eq 200 -and [Text.Encoding]::ASCII.GetString($pdfBytes,0,5) -eq '%PDF-') 'Authenticated PDF download failed.'
    $otherPdf=Invoke-WebRequest "$base$($generated.data.report.download_url)" -WebSession $otherBrowser -SkipHttpErrorCheck
    Assert-Auth ($otherPdf.StatusCode -eq 404) 'Cross-user PDF exposed.'
    $otherReports=Invoke-WebRequest "$base/index.php?page=reports" -WebSession $otherBrowser
    Assert-Auth ($otherReports.Content -notmatch 'Workflow daily') 'Cross-user report listing exposed.'
    $null = Invoke-RestMethod "$base/api.php?route=auth/logout" -Method Post -ContentType application/json -Body '{}' -Headers $otherHeaders -WebSession $otherBrowser
    [IO.File]::WriteAllText($csvPath,($csvRows[0]+"`n"+"Revalidation Candidate,,Workflow Renamed,$utcToday,,Medium,0,0"))
    $revalidation=Invoke-RestMethod "$base/api.php?route=task-import/preview" -Method Post -Form @{file=Get-Item $csvPath} -Headers $headers -WebSession $browser
    $deleted = Invoke-RestMethod "$base/api.php?route=categories/delete" -Method Post -ContentType application/json -Body (@{id=$categoryId}|ConvertTo-Json) -Headers $headers -WebSession $browser
    Assert-Auth ($deleted.data.categories.Count -eq 0) 'Category delete failed.'
    $changedImport=Invoke-WebRequest "$base/api.php?route=task-import/confirm" -Method Post -ContentType application/json -Body (@{batch_id=$revalidation.data.batch_id}|ConvertTo-Json) -Headers $headers -WebSession $browser -SkipHttpErrorCheck
    Assert-Auth ($changedImport.StatusCode -eq 409) 'Import did not revalidate category ownership before commit.'
    $page = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser
    $dashboardData = Invoke-RestMethod "$base/api.php?route=dashboard/data" -WebSession $browser
    Assert-Auth ($page.Content -match 'id="dashboard-data" aria-busy="true"' -and $dashboardData.data.html -match 'Workflow Today' -and $dashboardData.data.html -match 'Uncategorized') 'Category deletion lost tasks or Dashboard used stale data.'

    $navigationSamples = @{}
    $remoteUserChecks = 0
    $automaticSyncStayedOff = $true
    foreach ($pageName in @('dashboard','tasks','categories','shop','reports','loyalty-points','recurring-tasks','settings')) {
        $samples = @()
        for ($run = 1; $run -le 6; $run++) {
            $timer = [System.Diagnostics.Stopwatch]::StartNew()
            $response = Invoke-WebRequest "$base/index.php?page=$pageName" -WebSession $browser
            $timer.Stop()
            Assert-Auth ($response.StatusCode -eq 200 -and $response.Content -notmatch 'Fatal error|Unable to load') "Authenticated $pageName page failed."
            $timing = [string]::Join(', ', @($response.Headers['Server-Timing']))
            $phpMatch = [regex]::Match($timing, '(?:^|,)\s*php;dur=([0-9.]+)')
            $phpMs = if ($phpMatch.Success) { [double]$phpMatch.Groups[1].Value } else { [double]::NaN }
            $supabaseMs = 0.0
            foreach ($match in [regex]::Matches($timing, 'supabase;dur=([0-9.]+)')) { $supabaseMs += [double]$match.Groups[1].Value }
            $sessionMatch = [regex]::Match($timing, 'session;dur=([0-9.]+)')
            $sessionMs = if ($sessionMatch.Success) { [double]$sessionMatch.Groups[1].Value } else { [double]::NaN }
            if ($timing -match '/auth/v1/user') { $remoteUserChecks++ }
            if ($response.Content -notmatch '<meta name="automatic-sync-enabled" content="false">') { $automaticSyncStayedOff = $false }
            $samples += [pscustomobject]@{ Run=$run; TotalMs=$timer.Elapsed.TotalMilliseconds; PhpMs=$phpMs; SupabaseMs=$supabaseMs; SessionMs=$sessionMs; ServerTiming=$timing }
        }
        $warmSamples = @($samples | Select-Object -Skip 1 | Sort-Object TotalMs)
        $middle = $warmSamples[[int][math]::Floor($warmSamples.Count / 2)]
        $navigationSamples[$pageName] = [pscustomobject]@{
            WarmMinMs = [math]::Round($warmSamples[0].TotalMs, 1)
            WarmMedianMs = [math]::Round($middle.TotalMs, 1)
            WarmMaxMs = [math]::Round($warmSamples[-1].TotalMs, 1)
            WarmMedianPhpMs = if ([double]::IsNaN($middle.PhpMs)) { $null } else { [math]::Round($middle.PhpMs, 1) }
            WarmMedianSupabaseMs = [math]::Round($middle.SupabaseMs, 1)
            WarmMedianSessionMs = if ([double]::IsNaN($middle.SessionMs)) { $null } else { [math]::Round($middle.SessionMs, 1) }
        }
    }
    $navigationSamples.GetEnumerator() | Sort-Object Name | ForEach-Object {
        Write-Output ("Authenticated page {0}: five warm requests min/median/max {1}/{2}/{3} ms; median PHP {4} ms, Supabase calls {5} ms, session open {6} ms" -f $_.Name,$_.Value.WarmMinMs,$_.Value.WarmMedianMs,$_.Value.WarmMaxMs,$_.Value.WarmMedianPhpMs,$_.Value.WarmMedianSupabaseMs,$_.Value.WarmMedianSessionMs)
    }
    Assert-Auth ($remoteUserChecks -eq 0) 'Warm authenticated navigation repeated remote Supabase user verification.'
    Assert-Auth $automaticSyncStayedOff 'A page opted into automatic recurring or loyalty synchronization.'
    Write-Output 'Warm navigation verification: 48 authenticated page requests (40 warm samples), 0 remote user checks; automatic sync opt-in stayed false. This HTTP client does not execute page JavaScript.'

    $cleanupSql = "select set_config('request.jwt.claim.sub',(select id::text from auth.users where email='$email'),false); delete from public.tasks where user_id in (select id from auth.users where email='$email');"
    $cleanupOutput = $cleanupSql | docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1 -q 2>&1
    Assert-Auth ($LASTEXITCODE -eq 0) 'Local dashboard fixture cleanup failed.'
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
    $dashboard = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser
    Assert-Auth ($dashboard.Content -match 'data-auth-toast-flash[^>]*data-message="Welcome back!"[^>]*data-type="success"') 'Login success flash was not rendered on the Dashboard.'
    $dashboardRefresh = Invoke-WebRequest "$base/index.php?page=dashboard" -WebSession $browser
    Assert-Auth ($dashboardRefresh.Content -notmatch 'data-auth-toast-flash') 'Login success flash repeated after refresh.'
    $csrf = Invoke-RestMethod "$base/api.php?route=csrf" -WebSession $browser
    $headers['X-CSRF-Token'] = $csrf.data.token
    $null = Invoke-RestMethod "$base/api.php?route=auth/logout" -Method Post -ContentType application/json -Body '{}' -Headers $headers -WebSession $browser
    $loginPage = Invoke-WebRequest "$base/index.php?page=login" -WebSession $browser
    Assert-Auth ($loginPage.Content -match 'data-auth-toast-flash[^>]*data-message="Logged out successfully\."[^>]*data-type="success"') 'Logout success flash was not rendered on Login.'
    $loginRefresh = Invoke-WebRequest "$base/index.php?page=login" -WebSession $browser
    Assert-Auth ($loginRefresh.Content -notmatch 'data-auth-toast-flash') 'Logout success flash repeated after refresh.'
    'Workflow passed: Auth, category CRUD/isolation, task CRUD/status/stale-write protection/isolation, dashboard joins, CSRF and response privacy. Disposable Auth accounts retained; task/category fixtures removed.'
} finally {
    if ($server -and !$server.HasExited) { Stop-Process -Id $server.Id; $server.WaitForExit() }
    $env:MEROTASK_ENV=$oldMode; $env:APP_ENV=$oldApp
}
