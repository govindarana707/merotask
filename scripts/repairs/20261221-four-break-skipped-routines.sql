-- REVIEW/APPROVAL REQUIRED. Run only after restore_break_skipped_generation is deployed.
-- This is a one-day repair for exactly four reviewed daily routines, not a cursor rewind.
-- It arms normal authenticated generation; no existing task, history or LP row changes.
-- Abort rather than silently repair a different day, edited routine, or partial target set.
begin;
do $$
declare day date:=(now() at time zone 'Asia/Kathmandu')::date; n integer;
begin
 if day<>date '2026-12-21' then raise exception 'Repair expired: review current day and eligibility again';end if;
 perform pg_advisory_xact_lock(hashtextextended('5d82dd5e-029f-4dfc-b726-1bb54769f8c2',0));
 with targets(id,revision) as (values
 ('d23cf43e-d0ec-452f-bb08-2bab01f2be91'::uuid,0),
 ('604e15c0-052b-44b1-98a2-7991345de0bf'::uuid,0),
 ('50de9a2b-df6b-463e-94eb-b5d9d5d62781'::uuid,1),
 ('cd8b5413-2847-41ba-b33f-0262e07985ad'::uuid,4))
 update public.routines r set break_retry_date=day,break_retry_revision=r.revision
 from targets t where r.id=t.id and r.revision=t.revision
 and r.user_id='5d82dd5e-029f-4dfc-b726-1bb54769f8c2' and r.active and r.cursor_date=day and r.generated_count=6
 and coalesce((select timezone from public.user_settings where user_id=r.user_id),'Asia/Kathmandu')='Asia/Kathmandu'
 and r.config->>'frequency'='daily' and r.config->>'endCondition'='never'
 and nullif(r.config->>'dueTime','') is null and (r.config->>'startDate')::date<=day
 and not exists(select 1 from public.tasks x where x.user_id=r.user_id and x.source_routine_id=r.id and x.scheduled_date=day)
 and not exists(select 1 from public.break_periods b where b.user_id=r.user_id and b.cancelled_at is null
     and b.starts_at<=now() and coalesce(least(b.ends_at,b.resumed_at),'infinity'::timestamptz)>now())
 and exists(select 1 from public.break_periods b where b.user_id=r.user_id and b.cancelled_at is null
     and b.starts_at<((day+1)::timestamp at time zone 'Asia/Kathmandu')
     and coalesce(least(b.ends_at,b.resumed_at),'infinity'::timestamptz)>day::timestamp at time zone 'Asia/Kathmandu'
     and coalesce(least(b.ends_at,b.resumed_at),'infinity'::timestamptz)<=now());
 get diagnostics n=row_count;
 if n<>4 then raise exception 'Expected all four unchanged missing routines; found %. No changes committed.',n;end if;
end $$;
commit;
-- Then load Dashboard as the owner. Confirm exactly four Pending occurrences for this date,
-- original dates/timezone and LP configuration; refresh/login must not create more.
