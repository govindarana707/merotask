-- Simulated historical/expired periods are disposable fixtures; every change rolls back.
begin;
create temporary table reactivation_check on commit drop as select gen_random_uuid() owner_a,gen_random_uuid() owner_b,gen_random_uuid() expired_break,gen_random_uuid() routine_id;
grant select on reactivation_check to authenticated;
insert into auth.users(id,email) select owner_a,'resume-check-'||owner_a||'@example.invalid' from reactivation_check union all select owner_b,'resume-check-'||owner_b||'@example.invalid' from reactivation_check;
insert into public.break_periods(id,user_id,starts_at,ends_at,timezone)
select expired_break,owner_a,now()-interval '2 hours',now()+interval '1 hour','Asia/Kathmandu' from reactivation_check;
-- This fixture may cross midnight; use UTC for a separate historical scheduled date below.
insert into public.break_periods(user_id,starts_at,ends_at,timezone)
select owner_a,(((now() at time zone 'Asia/Kathmandu')::date-2)::timestamp at time zone 'Asia/Kathmandu'),
(((now() at time zone 'Asia/Kathmandu')::date-1)::timestamp at time zone 'Asia/Kathmandu'),'Asia/Kathmandu' from reactivation_check;
create function pg_temp.expire_fixture_break() returns void language sql security definer set search_path='' as $$
 update public.break_periods set ends_at=now()-interval '1 hour'
 where id=(select expired_break from pg_temp.reactivation_check);
$$;
select set_config('request.jwt.claim.sub',owner_a::text,true) from reactivation_check;
set local role authenticated;
do $$
declare f record;day date:=(now() at time zone 'Asia/Kathmandu')::date;timed uuid;untimed uuid;expired uuid;historical uuid;active_id uuid;ledger jsonb;expired_row jsonb;history_row jsonb;n integer;
begin
 select * into f from pg_temp.reactivation_check;
 insert into public.routines(id,user_id,config,cursor_date,generated_count) values(f.routine_id,f.owner_a,jsonb_build_object('name','Reactivation fixture','frequency','daily','startDate',day::text,'endCondition','never','priority','medium','completionReward',11,'failurePenalty',3),day,1);
 insert into public.tasks(user_id,title,due_date,scheduled_date,due_at,source_routine_id,completion_reward,failure_penalty)
 values(f.owner_a,'Timed eligible',day,day,now()+interval '1 hour',f.routine_id,11,3) returning id into timed;
 insert into public.tasks(user_id,title,due_date,scheduled_date,source_routine_id,failure_penalty)
 values(f.owner_a,'Date-only eligible',day,day,gen_random_uuid(),13) returning id into untimed;
 insert into public.tasks(user_id,title,due_date,scheduled_date,due_at,source_routine_id,failure_penalty)
 values(f.owner_a,'Deadline inside break',day,day,now()-interval '90 minutes',gen_random_uuid(),19) returning id into expired;
 insert into public.tasks(user_id,title,due_date,scheduled_date,source_routine_id,failure_penalty)
 values(f.owner_a,'Historical suspended',day-2,day-2,gen_random_uuid(),23) returning id into historical;
 perform pg_temp.expire_fixture_break();
 select to_jsonb(t) into expired_row from public.tasks t where id=expired;
 select to_jsonb(t) into history_row from public.tasks t where id=historical;
 perform public.sync_loyalty();
 if (select count(*) from public.tasks where id in(timed,untimed) and status='pending' and break_id=f.expired_break and revision=1)<>2 then raise exception 'Automatic expiry did not restore eligible existing rows';end if;
 if expired_row is distinct from (select to_jsonb(t) from public.tasks t where id=expired)
 or history_row is distinct from (select to_jsonb(t) from public.tasks t where id=historical) then raise exception 'Expired/historical rows changed';end if;
 if exists(select 1 from public.loyalty_transactions) then raise exception 'Protected deadline penalized';end if;
 perform public.sync_loyalty();
 if (select revision from public.tasks where id=timed)<>1 then raise exception 'Repeated sync rewrote restored task';end if;
 active_id:=public.create_break('immediate',null,null,'Second covering break');
 if (select count(*) from public.tasks where id in(timed,untimed) and status='suspended' and break_id=active_id)<>2 then raise exception 'Another break did not protect occurrences';end if;
 perform public.sync_loyalty();
 begin update public.tasks set status='pending' where id=timed;raise exception 'Active-break bypass allowed';exception when check_violation then null;end;
 perform public.resume_break(active_id);
 if (select count(*) from public.tasks where id in(timed,untimed) and status='pending')<>2 then raise exception 'Manual resume did not restore eligible occurrences';end if;
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Occurrence duplicated';end if;
 update public.tasks set status='in_progress' where id=timed;
 if (select status from public.tasks where id=timed)<>'in_progress' then raise exception 'Restored habit cannot start';end if;
 update public.tasks set status='completed' where id=timed;
 update public.tasks set status='pending' where id=timed;
 update public.tasks set status='completed' where id=timed;
 if (select count(*) from public.loyalty_transactions where task_id=timed and kind='reward' and points=11)<>1 then raise exception 'Reward lost/duplicated after resume';end if;
 select jsonb_agg(to_jsonb(l) order by id) into ledger from public.loyalty_transactions l;
 perform public.resume_break(active_id);perform public.sync_loyalty();perform public.sync_loyalty();
 if ledger is distinct from (select jsonb_agg(to_jsonb(l) order by id) from public.loyalty_transactions l) then raise exception 'Repeated settlement changed LP';end if;
 if expired_row is distinct from (select to_jsonb(t) from public.tasks t where id=expired)
 or history_row is distinct from (select to_jsonb(t) from public.tasks t where id=historical) then raise exception 'Protected history changed after manual resume';end if;
end $$;
reset role;
select set_config('request.jwt.claim.sub',owner_b::text,true) from reactivation_check;
set local role authenticated;
do $$declare f record;begin
 select * into f from pg_temp.reactivation_check;perform public.sync_loyalty();
 if exists(select 1 from public.tasks) or exists(select 1 from public.loyalty_transactions) then raise exception 'Owner isolation failed';end if;
 if merotask_private.protecting_break(f.owner_a,(now() at time zone 'Asia/Kathmandu')::date,null,'Asia/Kathmandu') is not null then raise exception 'Helper leaked foreign break';end if;
end $$;
reset role;
rollback;
select 'Passed: automatic/manual same-day restoration, other-break protection, immutable expired/historical rows, stable task IDs/cursors, one reward, no penalties for protected deadlines, idempotent settlement and ownership. Fixtures rolled back.' verification;
