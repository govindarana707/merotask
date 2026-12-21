param()
$ErrorActionPreference='Stop'
$root=Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$fixture=Get-Content -LiteralPath (Join-Path $PSScriptRoot 'four-routine-repair-fixture.sql') -Raw
$repair=(Get-Content -LiteralPath (Join-Path $root 'scripts/repairs/20261221-four-break-skipped-routines.sql') -Raw) -replace '(?m)^begin;\r?$','' -replace '(?m)^commit;\r?$',''
$verify=@'
select set_config('request.jwt.claim.sub','5d82dd5e-029f-4dfc-b726-1bb54769f8c2',true);
set local role authenticated;
do $$ declare r record;begin
 for r in select * from public.routines loop
 if public.generate_routine(r.id,r.revision,array[date '2026-12-21'],date '2026-12-21','Asia/Kathmandu')<>1 then raise exception 'Repair did not recover each target';end if;
 if public.generate_routine(r.id,r.revision,array[date '2026-12-21'],date '2026-12-21','Asia/Kathmandu')<>0 then raise exception 'Repair duplicate';end if;
 end loop;
 if (select count(*) from public.tasks where status='pending')<>4 or exists(select 1 from public.loyalty_transactions) or exists(select 1 from public.routines where generated_count<>7 or cursor_date<>date '2026-12-21') then raise exception 'Repair changed unexpected records';end if;
end $$;
reset role;
rollback;
select 'Passed: exact four-routine repair, unique tasks, unchanged cursor, correct count increments and no LP changes. Rolled back.' verification;
'@
($fixture+$repair+$verify) | docker exec -i supabase_db_merotask-local psql -U postgres -d postgres -v ON_ERROR_STOP=1 -q
if($LASTEXITCODE -ne 0){throw 'Local four-routine repair regression failed.'}
