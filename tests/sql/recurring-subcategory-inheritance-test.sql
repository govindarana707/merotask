-- Transaction-only hosted verification: all fixtures and LP events are rolled back.
begin;
create temporary table recurring_subcategory_check on commit drop as
select gen_random_uuid() as owner_a,gen_random_uuid() as owner_b,gen_random_uuid() as parent_id,
       gen_random_uuid() as old_child,gen_random_uuid() as new_child,gen_random_uuid() as routine_id;
grant select on recurring_subcategory_check to authenticated;
insert into auth.users(id,email)
select owner_a,'routine-check-'||owner_a||'@example.invalid' from recurring_subcategory_check
union all select owner_b,'routine-check-'||owner_b||'@example.invalid' from recurring_subcategory_check;
insert into public.categories(id,user_id,name,icon)
select parent_id,owner_a,'Disposable recurring check','layers' from recurring_subcategory_check;
insert into public.subcategories(id,user_id,category_id,name)
select old_child,owner_a,parent_id,'Original' from recurring_subcategory_check
union all select new_child,owner_a,parent_id,'Future' from recurring_subcategory_check;
select set_config('request.jwt.claim.sub',owner_a::text,true) from recurring_subcategory_check;
set local role authenticated;
do $$
declare f record; day date:=(now() at time zone 'Asia/Kathmandu')::date; historical jsonb; current_task public.tasks; n integer;
begin
 select * into f from pg_temp.recurring_subcategory_check;
 insert into public.routines(id,user_id,category_id,subcategory_id,config)
 values(f.routine_id,f.owner_a,f.parent_id,f.old_child,jsonb_build_object('name','Disposable recurring check','frequency','daily',
     'startDate',(day-1)::text,'endCondition','never','priority','medium','completionReward',7,'failurePenalty',3,'dueTime','23:59'));
 n:=public.generate_routine(f.routine_id,0,array[day-1,day,day+1],day-1,'Asia/Kathmandu');
 if n<>1 then raise exception 'Historical generation boundary failed'; end if;
 select to_jsonb(t) into historical from public.tasks t where source_routine_id=f.routine_id and scheduled_date=day-1;
 if historical->>'subcategory_id'<>f.old_child::text then raise exception 'Historical subcategory inheritance failed'; end if;
 update public.routines set subcategory_id=f.new_child,revision=1 where id=f.routine_id;
 if public.generate_routine(f.routine_id,0,array[day],day,'Asia/Kathmandu')<>0 then raise exception 'Stale revision allowed'; end if;
 if public.generate_routine(f.routine_id,1,array[day-1,day,day+1],day,'Asia/Kathmandu')<>1 then raise exception 'New occurrence generation failed'; end if;
 if public.generate_routine(f.routine_id,1,array[day-1,day],day,'Asia/Kathmandu')<>0 then raise exception 'Duplicate prevention failed'; end if;
 if historical is distinct from (select to_jsonb(t) from public.tasks t where source_routine_id=f.routine_id and scheduled_date=day-1) then raise exception 'Historical occurrence was modified'; end if;
 select * into current_task from public.tasks where source_routine_id=f.routine_id and scheduled_date=day;
 if current_task.subcategory_id is distinct from f.new_child or current_task.category_id is distinct from f.parent_id
    or current_task.due_date<>day or current_task.due_timezone<>'Asia/Kathmandu'
    or current_task.due_at is distinct from (day+time '23:59') at time zone 'Asia/Kathmandu'
    or current_task.completion_reward<>7 or current_task.failure_penalty<>3 then raise exception 'Occurrence inheritance/date/timezone/LP fields changed'; end if;
 if (select generated_count from public.routines where id=f.routine_id)<>2 then raise exception 'Generated count incorrect'; end if;
 begin
  perform public.generate_routine(f.routine_id,1,array[day+1],day+1,'Asia/Kathmandu');
  raise exception 'Future generation boundary accepted';
 exception when raise_exception then if sqlerrm<>'Invalid generation timezone or date' then raise; end if; end;
 begin
  perform public.generate_routine(f.routine_id,1,array[day],day,'UTC');
  raise exception 'Wrong timezone accepted';
 exception when raise_exception then if sqlerrm<>'Invalid generation timezone or date' then raise; end if; end;
 update public.tasks set status='completed' where id=current_task.id;
 update public.tasks set status='pending' where id=current_task.id;
 update public.tasks set status='completed' where id=current_task.id;
 if (select count(*) from public.loyalty_transactions where task_id=current_task.id and kind='reward' and points=7)<>1
    or exists(select 1 from public.loyalty_transactions where task_id=current_task.id and kind='penalty') then raise exception 'LP reward or idempotency changed'; end if;
end $$;
reset role;
select set_config('request.jwt.claim.sub',owner_b::text,true) from recurring_subcategory_check;
set local role authenticated;
do $$
declare f record;
begin
 select * into f from pg_temp.recurring_subcategory_check;
 if exists(select 1 from public.tasks where source_routine_id=f.routine_id) then raise exception 'Cross-owner task visibility'; end if;
 if public.generate_routine(f.routine_id,1,array[(now() at time zone 'Asia/Kathmandu')::date],(now() at time zone 'Asia/Kathmandu')::date,'Asia/Kathmandu')<>0 then raise exception 'Cross-owner generation allowed'; end if;
 update public.routines set subcategory_id=f.old_child where id=f.routine_id;
 if found then raise exception 'Cross-owner routine edit allowed'; end if;
end $$;
reset role;
set local role anon;
do $$ begin
 if has_function_privilege(current_user,'public.generate_routine(uuid,integer,date[],date,text)','execute') then raise exception 'Anonymous generator access allowed'; end if;
end $$;
reset role;
rollback;
select 'Passed: inheritance, historical preservation, future boundaries, stale revisions, ownership, LP and duplicate prevention. All fixtures rolled back.' as verification;
