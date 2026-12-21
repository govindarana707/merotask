-- All fixtures roll back. This specifically covers missing occurrences, not reactivation.
begin;
create temporary table generation_check as select gen_random_uuid() owner_id,gen_random_uuid() routine_id;
grant select on generation_check to authenticated;
insert into auth.users(id,email) select owner_id,'retry-'||owner_id||'@example.invalid' from generation_check;
select set_config('request.jwt.claim.sub',owner_id::text,true) from generation_check;
set local role authenticated;
do $$
declare f record;day date:=(now() at time zone 'Asia/Kathmandu')::date;b uuid;n int;task uuid;
begin
 select * into f from pg_temp.generation_check;
 b:=public.create_break('immediate',null,null,'Missing occurrence regression');
 insert into public.routines(id,user_id,config) values(f.routine_id,f.owner_id,jsonb_build_object('name','Retry fixture','frequency','daily','startDate',day::text,'endCondition','after_occurrences','occurrenceCount',2,'priority','medium','completionReward',7,'failurePenalty',3));
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Generated during active break';end if;
 if not exists(select 1 from public.routines where id=f.routine_id and cursor_date=day and break_retry_date=day and break_retry_revision=0 and generated_count=0) then raise exception 'Lost retry marker';end if;
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Generated during repeated active sync';end if;
 perform public.resume_break(b);
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>1 then raise exception 'Manual resume failed to generate';end if;
 select id into task from public.tasks where source_routine_id=f.routine_id;
 if not exists(select 1 from public.tasks where id=task and status='pending' and break_id is null and scheduled_date=day and due_timezone='Asia/Kathmandu') then raise exception 'Insert trigger suspended recovered occurrence';end if;
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Duplicate generated';end if;
 update public.tasks set status='in_progress' where id=task;
 update public.tasks set status='completed' where id=task;
 perform public.sync_loyalty();perform public.resume_break(b);
 if (select sum(points) from public.loyalty_transactions)<>7 or (select generated_count from public.routines where id=f.routine_id)<>1 then raise exception 'LP or cap changed';end if;
 -- Consumed historical dates cannot reopen even if callers resubmit them.
 delete from public.tasks where id=task;
 if public.generate_routine(f.routine_id,0,array[day-1,day],day,'Asia/Kathmandu')<>0 then raise exception 'Deleted occurrence regenerated';end if;
end $$;
reset role;
-- Model automatic expiry after generation while active, including a timed occurrence.
insert into public.break_periods(user_id,starts_at,ends_at,timezone)
select owner_id,now()-interval '2 hours',now()+interval '1 hour','Asia/Kathmandu' from generation_check;
set local role authenticated;
insert into public.routines(user_id,config)
select owner_id,jsonb_build_object('name',name,'frequency','daily','startDate',((now() at time zone 'Asia/Kathmandu')::date-1)::text,'endCondition','never','priority','medium','completionReward',5,'failurePenalty',3,'dueTime',due)
from generation_check cross join (values('Automatic missing',''),('Timed missing',to_char((now() at time zone 'Asia/Kathmandu')+interval '1 minute','HH24:MI'))) v(name,due);
select public.generate_routine(id,0,array[(now() at time zone 'Asia/Kathmandu')::date],(now() at time zone 'Asia/Kathmandu')::date,'Asia/Kathmandu') from public.routines where config->>'name' in ('Automatic missing','Timed missing');
reset role;
update public.break_periods set ends_at=now()-interval '1 minute' where user_id=(select owner_id from generation_check) and resumed_at is null;
set local role authenticated;
do $$ declare r record;day date:=(now() at time zone 'Asia/Kathmandu')::date;begin
 for r in select * from public.routines where config->>'name' in ('Automatic missing','Timed missing') loop
 if public.generate_routine(r.id,0,array[day],day,'Asia/Kathmandu')<>1 then raise exception 'Automatic expiry generation failed';end if;
 if public.generate_routine(r.id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Automatic duplicate';end if;
 end loop;
 if exists(select 1 from public.tasks where status<>'pending') then raise exception 'Automatic insert suspension';end if;
end $$;
reset role;
-- A yesterday marker is never retried today; normal generation advances to today only.
insert into public.routines(user_id,config,cursor_date,break_retry_date,break_retry_revision)
select owner_id,jsonb_build_object('name','Next-day retry expiry','frequency','daily','startDate',((now() at time zone 'Asia/Kathmandu')::date-1)::text,'endCondition','never','priority','medium','completionReward',5,'failurePenalty',3),
(now() at time zone 'Asia/Kathmandu')::date-1,(now() at time zone 'Asia/Kathmandu')::date-1,0 from generation_check;
set local role authenticated;
do $$ declare r record;day date:=(now() at time zone 'Asia/Kathmandu')::date;begin
 select * into r from public.routines where config->>'name'='Next-day retry expiry';
 if public.generate_routine(r.id,0,array[day-1,day],day,'Asia/Kathmandu')<>1
 or exists(select 1 from public.tasks where source_routine_id=r.id and scheduled_date<>day) then raise exception 'Next-day generated skipped history';end if;
 -- Simulate an occurrence skipped earlier today whose deadline has now expired inside a break.
 insert into public.routines(user_id,config,cursor_date,break_retry_date,break_retry_revision)
 values(r.user_id,jsonb_build_object('name','Expired retry','frequency','daily','startDate',day::text,'endCondition','never','priority','medium','completionReward',5,'failurePenalty',3,'dueTime',to_char(now() at time zone 'Asia/Kathmandu','HH24:MI')),day,day,0) returning * into r;
 if public.generate_routine(r.id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Expired skipped deadline regenerated';end if;
end $$;
reset role;
rollback;
select 'Passed: skipped generation marker, manual/automatic resume, cap, dates/timezone, Start/Complete/reward, idempotency and deleted-history protection.' verification;
