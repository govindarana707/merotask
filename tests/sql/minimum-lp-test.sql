begin;
create temporary table minimum_lp_check on commit drop as select gen_random_uuid() owner_a,gen_random_uuid() owner_b;
grant select on minimum_lp_check to authenticated;
insert into auth.users(id,email) select owner_a,'floor-check-'||owner_a||'@example.invalid' from minimum_lp_check union all select owner_b,'floor-check-'||owner_b||'@example.invalid' from minimum_lp_check;
-- Exercise the ledger guard itself, independent of PHP and the settlement RPC.
do $$
declare f record;first_id uuid:=gen_random_uuid();second_id uuid:=gen_random_uuid();third_id uuid:=gen_random_uuid();history jsonb;n integer;
begin
 select * into f from pg_temp.minimum_lp_check;
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,first_id,'First','penalty',-95),(f.owner_a,second_id,'Partial','penalty',-30),(f.owner_a,third_id,'Zero','penalty',-20);
 if (select sum(points) from public.loyalty_transactions where user_id=f.owner_a)<>-100
 or (select points from public.loyalty_transactions where task_id=second_id)<>-5
 or (select points from public.loyalty_transactions where task_id=third_id)<>0 then raise exception 'Floor/partial/zero deductions failed';end if;
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,gen_random_uuid(),'Reward','reward',20);
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,third_id,'Previously settled zero','penalty',-20) on conflict(user_id,task_id,kind) do nothing;
 if (select sum(points) from public.loyalty_transactions where user_id=f.owner_a)<>-80 then raise exception 'Zero settlement was charged after earning points';end if;
 select jsonb_agg(to_jsonb(l) order by id) into history from public.loyalty_transactions l where user_id=f.owner_a;
 begin update public.loyalty_transactions set points=points-1 where user_id=f.owner_a;raise exception 'History update allowed';exception when insufficient_privilege then null;end;
 begin delete from public.loyalty_transactions where user_id=f.owner_a;raise exception 'History delete allowed';exception when insufficient_privilege then null;end;
 if history is distinct from (select jsonb_agg(to_jsonb(l) order by id) from public.loyalty_transactions l where user_id=f.owner_a) then raise exception 'History changed';end if;
 begin insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,gen_random_uuid(),'Floor bypass','redemption',-21);raise exception 'Negative insert bypassed floor';exception when check_violation then null;end;
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,gen_random_uuid(),'Remaining','penalty',-35);
 if (select sum(points) from public.loyalty_transactions where user_id=f.owner_a)<>-100 then raise exception 'Subsequent deduction failed';end if;
 -- A second owner keeps independent capacity, including rows inserted by one statement.
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_b,gen_random_uuid(),'Bulk A','penalty',-80),(f.owner_b,gen_random_uuid(),'Bulk B','penalty',-80);
 if (select sum(points) from public.loyalty_transactions where user_id=f.owner_b)<>-100 then raise exception 'Multirow insert overshot floor';end if;
end $$;
select set_config('request.jwt.claim.sub',owner_a::text,true) from minimum_lp_check;
set local role authenticated;
do $$declare f record;t uuid;funding uuid;reward_id uuid;request_id uuid:=gen_random_uuid();day date:=(now() at time zone 'Asia/Kathmandu')::date;begin
 select * into f from pg_temp.minimum_lp_check;
 insert into public.tasks(user_id,title,due_date,scheduled_date,source_routine_id,failure_penalty) values(f.owner_a,'Missed zero fixture',day-1,day-1,gen_random_uuid(),9) returning id into t;
 perform public.sync_loyalty();perform public.sync_loyalty();
 if not exists(select 1 from public.tasks where id=t and status='missed') or (select count(*) from public.loyalty_transactions where task_id=t and kind='penalty' and points=0)<>1 then raise exception 'Missed/zero settlement tracking failed';end if;
 if exists(select 1 from public.loyalty_transactions where user_id=f.owner_b) then raise exception 'Foreign ledger visible';end if;
 begin insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,gen_random_uuid(),'Forged reward','reward',100);raise exception 'Direct owner insertion allowed';exception when insufficient_privilege then null;end;
 insert into public.rewards(user_id,name,category,price) values(f.owner_a,'Shop floor fixture','Other',70) returning id into reward_id;
 begin
  perform public.redeem_reward(reward_id,request_id,70,0);raise exception 'Negative balance redeemed a reward';
 exception when raise_exception then if sqlerrm<>'Insufficient points' then raise;end if;end;
 insert into public.tasks(user_id,title,due_date,completion_reward) values(f.owner_a,'Shop funding after floor',day,200) returning id into funding;
 update public.tasks set status='completed' where id=funding;
 if (select sum(points) from public.loyalty_transactions)<>100 then raise exception 'Full reward changed at floor';end if;
 perform public.redeem_reward(reward_id,request_id,70,0);perform public.redeem_reward(reward_id,request_id,70,0);
 if (select sum(points) from public.loyalty_transactions)<>30 or (select count(*) from public.redemptions)<>1 then raise exception 'Shop charge or duplicate prevention changed';end if;
end $$;
reset role;
do $$declare f record;begin
 select * into f from pg_temp.minimum_lp_check;
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,f.owner_a,'Adjustment fixture','adjustment',1) on conflict(user_id,task_id,kind) do nothing;
 insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(f.owner_a,f.owner_a,'Adjustment retry','adjustment',88) on conflict(user_id,task_id,kind) do nothing;
 if (select count(*) from public.loyalty_transactions where user_id=f.owner_a and kind='adjustment')<>1
 or (select sum(points) from public.loyalty_transactions where user_id=f.owner_a)<>31 then raise exception 'One-time adjustment duplicated';end if;
end $$;
rollback;
-- Reject fixed-snapshot writes rather than allowing stale headroom at higher isolation.
begin isolation level repeatable read;
do $$declare owner_id uuid:=gen_random_uuid();begin
 insert into auth.users(id,email) values(owner_id,'floor-isolation-'||owner_id||'@example.invalid');
 begin
  insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points) values(owner_id,gen_random_uuid(),'Fixed snapshot','penalty',-101);
  raise exception 'Fixed-snapshot ledger write allowed';
 exception when sqlstate '25000' then null;end;
end $$;
rollback;
select 'Passed: -100 floor, partial/zero settlement, reward headroom, no deferred debt, bulk inserts, append-only history, missed records and ownership. Fixtures rolled back.' verification;
