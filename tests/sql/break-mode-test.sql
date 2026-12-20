-- Disposable fixtures only; this entire verification rolls back.
begin;
create temporary table break_check on commit drop as select gen_random_uuid() owner_a,gen_random_uuid() owner_b,gen_random_uuid() routine_id;
grant select on break_check to authenticated;
insert into auth.users(id,email) select owner_a,'break-check-'||owner_a||'@example.invalid' from break_check union all select owner_b,'break-check-'||owner_b||'@example.invalid' from break_check;
-- Simulate an automatically expired break and a manually resumed break in the past.
insert into public.break_periods(user_id,starts_at,ends_at,timezone,reason)
select owner_a,((now() at time zone 'Asia/Kathmandu')::date-5)::timestamp at time zone 'Asia/Kathmandu',
((now() at time zone 'Asia/Kathmandu')::date-3)::timestamp at time zone 'Asia/Kathmandu','Asia/Kathmandu','Expired fixture' from break_check;
insert into public.break_periods(user_id,starts_at,resumed_at,timezone,reason)
select owner_a,((now() at time zone 'Asia/Kathmandu')::date-2)::timestamp at time zone 'Asia/Kathmandu',
(((now() at time zone 'Asia/Kathmandu')::date-1)+time '12:00') at time zone 'Asia/Kathmandu','Asia/Kathmandu','Resumed fixture' from break_check;
select set_config('request.jwt.claim.sub',owner_a::text,true) from break_check;
set local role authenticated;
do $$
declare f record;day date:=(now() at time zone 'Asia/Kathmandu')::date;old_id uuid;normal_id uuid;covered_id uuid;history jsonb;ledger jsonb;n integer;
begin
 select * into f from pg_temp.break_check;
 insert into public.routines(id,user_id,config) values(f.routine_id,f.owner_a,jsonb_build_object('name','Break capped fixture','frequency','daily','startDate',(day-6)::text,'endCondition','after_occurrences','occurrenceCount',3,'priority','medium','completionReward',7,'failurePenalty',3));
 -- Four paused dates must not consume the cap, and resuming at midday covers that whole date.
 n:=public.generate_routine(f.routine_id,0,array[day-6,day-5,day-4,day-3,day-2,day-1,day],day,'Asia/Kathmandu');
 if n<>3 or (select array_agg(scheduled_date order by scheduled_date) from public.tasks where source_routine_id=f.routine_id) is distinct from array[day-6,day-3,day] then raise exception 'Break skipping/cap/expiry/resume boundary failed';end if;
 if (select cursor_date from public.routines where id=f.routine_id)<>day or (select generated_count from public.routines where id=f.routine_id)<>3 then raise exception 'Cursor or count changed';end if;
 if public.generate_routine(f.routine_id,0,array[day-5,day-4,day-2,day-1,day],day,'Asia/Kathmandu')<>0 then raise exception 'Backlog or duplicate generated';end if;
 -- Direct inserts cannot award LP for a suspended date, even when synchronization was delayed.
 insert into public.tasks(user_id,title,due_date,scheduled_date,source_routine_id,failure_penalty,completion_reward)
 values(f.owner_a,'Covered historical fixture',day-4,day-4,gen_random_uuid(),19,23) returning id into covered_id;
 if not exists(select 1 from public.tasks where id=covered_id and status='suspended' and break_id is not null) then raise exception 'Insert protection failed';end if;
 begin update public.tasks set status='completed' where id=covered_id;raise exception 'Suspended completion accepted';exception when check_violation then null;end;
 begin update public.tasks set status='pending' where id=covered_id;raise exception 'Suspended reopening accepted';exception when check_violation then null;end;
 insert into public.tasks(user_id,title,due_date,failure_penalty) values(f.owner_a,'Normal overdue fixture',day-4,5) returning id into normal_id;
 perform public.sync_loyalty();
 if (select count(*) from public.loyalty_transactions where user_id=f.owner_a)<>3 or (select sum(points) from public.loyalty_transactions where user_id=f.owner_a)<>-11 then raise exception 'Prior penalties or normal tasks changed';end if;
 if exists(select 1 from public.loyalty_transactions where task_id=covered_id) then raise exception 'Suspended occurrence received LP';end if;
 if (select count(*) from public.tasks where source_routine_id=f.routine_id and status='missed')<>2 then raise exception 'Existing missed lifecycle changed';end if;
 select jsonb_agg(to_jsonb(t) order by id) into ledger from public.loyalty_transactions t where user_id=f.owner_a;
 select jsonb_agg(to_jsonb(t) order by id) into history from public.tasks t where user_id=f.owner_a;
 perform public.sync_loyalty();perform public.sync_loyalty();
 if ledger is distinct from (select jsonb_agg(to_jsonb(t) order by id) from public.loyalty_transactions t where user_id=f.owner_a)
 or history is distinct from (select jsonb_agg(to_jsonb(t) order by id) from public.tasks t where user_id=f.owner_a) then raise exception 'Repeated sync changed history or duplicated LP';end if;
 select id into old_id from public.tasks where source_routine_id=f.routine_id and scheduled_date=day-6;
 delete from public.tasks where id in(old_id,covered_id,normal_id);
 if ledger is distinct from (select jsonb_agg(to_jsonb(t) order by id) from public.loyalty_transactions t where user_id=f.owner_a) then raise exception 'Deletion reversed penalties';end if;
 -- Ordinary users cannot backdate, mutate or delete stored break history.
 begin insert into public.break_periods(user_id,starts_at,timezone) values(f.owner_a,now()-interval '1 day','Asia/Kathmandu');raise exception 'Direct insert allowed';exception when insufficient_privilege then null;end;
 begin update public.break_periods set reason='Changed';raise exception 'Direct update allowed';exception when insufficient_privilege then null;end;
 begin delete from public.break_periods;raise exception 'History deletion allowed';exception when insufficient_privilege then null;end;
 begin perform public.create_break('scheduled',day-1,null,null);raise exception 'Backdating accepted';exception when invalid_parameter_value then null;end;
 if merotask_private.covering_break(f.owner_a,day-5,null,'UTC') is null then raise exception 'Captured timezone overlap failed';end if;
end $$;
do $$
declare f record;day date:=(now() at time zone 'Asia/Kathmandu')::date;planned uuid;active_id uuid;done_id uuid;normal_id uuid;ledger jsonb;
begin
 select * into f from pg_temp.break_check;
 insert into public.tasks(user_id,title,due_date,scheduled_date,source_routine_id,completion_reward)
 values(f.owner_a,'Completed habit before break',day,day,gen_random_uuid(),7) returning id into done_id;
 update public.tasks set status='completed' where id=done_id;
 insert into public.tasks(user_id,title,due_date,scheduled_date,due_at,source_routine_id,failure_penalty)
 values(f.owner_a,'Earlier timed deadline',day,day,now()-interval '1 minute',gen_random_uuid(),7);
 planned:=public.create_break('scheduled',day+2,day+4,'Planned fixture');
 if not exists(select 1 from public.break_periods where id=planned and starts_at=(day+2)::timestamp at time zone 'Asia/Kathmandu' and ends_at=(day+4)::timestamp at time zone 'Asia/Kathmandu') then raise exception 'Scheduled timezone dates failed';end if;
 begin perform public.create_break('scheduled',day+3,day+5,null);raise exception 'Scheduled overlap accepted';exception when sqlstate 'PT409' then null;end;
 perform public.resume_break(planned);perform public.resume_break(planned);
 if not exists(select 1 from public.break_periods where id=planned and cancelled_at is not null) then raise exception 'Scheduled cancellation failed';end if;
 active_id:=public.create_break('immediate',null,null,'Indefinite fixture');
 if not exists(select 1 from public.break_periods where id=active_id and starts_at=now() and ends_at is null) then raise exception 'Immediate/indefinite dates failed';end if;
 begin perform public.create_break('immediate',null,null,null);raise exception 'Active overlap accepted';exception when sqlstate 'PT409' then null;end;
 if not exists(select 1 from public.tasks where source_routine_id=f.routine_id and scheduled_date=day and status='suspended' and break_id=active_id) then raise exception 'Existing occurrence not suspended';end if;
 if not exists(select 1 from public.tasks where id=done_id and status='completed' and break_id is null) then raise exception 'Completed history changed';end if;
 if not exists(select 1 from public.tasks where title='Earlier timed deadline' and status='missed') then raise exception 'Pre-break deadline excused';end if;
 if (select count(*) from public.loyalty_transactions where kind='penalty')<>4 or (select sum(points) from public.loyalty_transactions)<>-11 then raise exception 'Pre-break settlement/reward changed';end if;
 insert into public.tasks(user_id,title,due_date,completion_reward) values(f.owner_a,'Normal during break',day,2) returning id into normal_id;
 update public.tasks set status='completed' where id=normal_id;
 if (select sum(points) from public.loyalty_transactions)<>-9 then raise exception 'Normal reward changed during break';end if;
 select jsonb_agg(to_jsonb(t) order by id) into ledger from public.loyalty_transactions t;
 perform public.sync_loyalty();perform public.resume_break(active_id);perform public.resume_break(active_id);perform public.sync_loyalty();
 if not exists(select 1 from public.break_periods where id=active_id and resumed_at is not null) then raise exception 'Manual resume failed';end if;
 if ledger is distinct from (select jsonb_agg(to_jsonb(t) order by id) from public.loyalty_transactions t) then raise exception 'Resume duplicated/reversed LP';end if;
end $$;
reset role;
select set_config('request.jwt.claim.sub',owner_b::text,true) from break_check;
set local role authenticated;
do $$ declare f record;begin
 select * into f from pg_temp.break_check;
 if exists(select 1 from public.break_periods) or exists(select 1 from public.tasks) or exists(select 1 from public.loyalty_transactions) then raise exception 'Owner isolation failed';end if;
 if merotask_private.covering_break(f.owner_a,(now() at time zone 'Asia/Kathmandu')::date-5,null,'Asia/Kathmandu') is not null then raise exception 'Helper leaked foreign break';end if;
end $$;
reset role;
rollback;
select 'Passed: expired/manual break boundaries, no backlog, occurrence cap/cursor, suspended LP protection, one-time prior penalties, normal tasks, immutable history and owner isolation. Fixtures rolled back.' as verification;
