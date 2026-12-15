-- Run as an administrative test connection; all disposable fixtures are rolled back.
begin;
create temporary table import_subcategory_check on commit drop as select
 gen_random_uuid() as owner_a,gen_random_uuid() as owner_b,gen_random_uuid() as parent_a,
 gen_random_uuid() as other_parent,gen_random_uuid() as parent_b,gen_random_uuid() as child_a,
 gen_random_uuid() as second_child,gen_random_uuid() as child_b,gen_random_uuid() as batch_id;
grant select on import_subcategory_check to authenticated;
insert into auth.users(id,email) select owner_a,'import-check-'||owner_a||'@example.invalid' from import_subcategory_check
 union all select owner_b,'import-check-'||owner_b||'@example.invalid' from import_subcategory_check;
insert into public.categories(id,user_id,name,icon)
 select parent_a,owner_a,'Import parent','layers' from import_subcategory_check
 union all select other_parent,owner_a,'Other parent','layers' from import_subcategory_check
 union all select parent_b,owner_b,'Import parent','layers' from import_subcategory_check;
insert into public.subcategories(id,user_id,category_id,name)
 select child_a,owner_a,parent_a,'Reading' from import_subcategory_check
 union all select second_child,owner_a,parent_a,'Writing' from import_subcategory_check
 union all select child_b,owner_b,parent_b,'Foreign' from import_subcategory_check;
select set_config('request.jwt.claim.sub',owner_a::text,true) from import_subcategory_check;
set local role authenticated;
do $$
declare f record;r jsonb;blank_row jsonb;bad jsonb;result jsonb;failure_batch uuid;variant integer;task_id uuid;
begin
 select * into f from pg_temp.import_subcategory_check;
 r:=jsonb_build_object('title','Import child fixture','description','Example','category_id',f.parent_a,'subcategory_id',f.child_a,
 'due_date',((now() at time zone 'Asia/Kathmandu')::date+2)::text,'due_time','18:00','priority','medium','completion_reward',7,'failure_penalty',3);
 blank_row:=(r-'subcategory_id')||jsonb_build_object('title','Legacy blank fixture');
 result:=public.import_tasks(f.batch_id,jsonb_build_array(r,blank_row),'Asia/Kathmandu');
 if result<>jsonb_build_object('imported',2,'duplicates',0) then raise exception 'Valid/legacy import failed';end if;
 if not exists(select 1 from public.tasks where user_id=f.owner_a and title='Import child fixture' and subcategory_id=f.child_a and category_id=f.parent_a and completion_reward=7 and failure_penalty=3 and status='pending' and due_timezone='Asia/Kathmandu') then raise exception 'Reference/LP fields not persisted';end if;
 if not exists(select 1 from public.tasks where user_id=f.owner_a and title='Legacy blank fixture' and subcategory_id is null) then raise exception 'Legacy blank rejected';end if;
 if public.import_tasks(f.batch_id,jsonb_build_array(r,blank_row),'Asia/Kathmandu')<>result then raise exception 'Batch retry changed result';end if;
 bad:=r||jsonb_build_object('subcategory_id',f.second_child);
 if public.import_tasks(gen_random_uuid(),jsonb_build_array(bad),'Asia/Kathmandu')<>jsonb_build_object('imported',0,'duplicates',1) then raise exception 'Duplicate key changed to include subcategory';end if;
 bad:=r||jsonb_build_object('title','Explicit blank fixture','subcategory_id','');
 if (public.import_tasks(gen_random_uuid(),jsonb_build_array(bad),'Asia/Kathmandu')->>'imported')::integer<>1 then raise exception 'Explicit blank failed';end if;
 for variant in 1..3 loop
  failure_batch:=gen_random_uuid();bad:=r||case variant
   when 1 then jsonb_build_object('title','Reject owner','subcategory_id',f.child_b)
   when 2 then jsonb_build_object('title','Reject parent','category_id',f.other_parent)
   else jsonb_build_object('title','Reject missing parent','category_id',null) end;
  begin
   perform public.import_tasks(failure_batch,jsonb_build_array(r||jsonb_build_object('title','Must roll back'),bad),'Asia/Kathmandu');
   raise exception 'Invalid relationship accepted';
  exception when raise_exception then if sqlerrm<>'Subcategory changed' then raise;end if;end;
  if exists(select 1 from public.tasks where user_id=f.owner_a and title='Must roll back') or exists(select 1 from public.task_import_batches where id=failure_batch) then raise exception 'Batch was not atomic';end if;
 end loop;
 if (select count(*) from public.tasks where user_id=f.owner_a)<>3 then raise exception 'Duplicate/rejected batch changed row count';end if;
 if exists(select 1 from public.loyalty_transactions where user_id=f.owner_a) then raise exception 'Import awarded points';end if;
 select id into task_id from public.tasks where user_id=f.owner_a and title='Import child fixture';
 update public.tasks set status='completed' where id=task_id;
 update public.tasks set status='pending' where id=task_id;
 update public.tasks set status='completed' where id=task_id;
 if (select count(*) from public.loyalty_transactions where user_id=f.owner_a and kind='reward' and points=7)<>1 then raise exception 'LP reward idempotency changed';end if;
end $$;
reset role;
select set_config('request.jwt.claim.sub',owner_b::text,true) from import_subcategory_check;
set local role authenticated;
do $$
declare f record;
begin
 select * into f from pg_temp.import_subcategory_check;
 if exists(select 1 from public.tasks where user_id=f.owner_a) or exists(select 1 from public.task_import_batches where id=f.batch_id) then raise exception 'Cross-owner visibility';end if;
end $$;
reset role;
rollback;
select 'Passed: valid/blank/legacy persistence, owner and parent rejection, unchanged duplicate key, atomic rollback, batch retries and LP idempotency. Fixtures rolled back.' as verification;
