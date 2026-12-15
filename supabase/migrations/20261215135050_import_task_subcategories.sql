-- Persist optional subcategories inside the existing atomic import function.
create or replace function merotask_private.import_tasks(p_batch uuid,p_rows jsonb,p_timezone text) returns jsonb
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();prior public.task_import_batches;item jsonb;category uuid;subcategory uuid;due date;due_time text;inserted integer:=0;skipped integer:=0;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501';end if;
    if jsonb_typeof(p_rows)<>'array' or jsonb_array_length(p_rows)>500 then raise exception 'Invalid import batch';end if;
    if p_timezone<>coalesce((select timezone from public.user_settings where user_id=owner_id),'Asia/Kathmandu') then raise exception 'Timezone changed';end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    select * into prior from public.task_import_batches where id=p_batch and user_id=owner_id;
    if found then return jsonb_build_object('imported',prior.imported,'duplicates',prior.duplicates);end if;
    for item in select value from jsonb_array_elements(p_rows) loop
        category:=nullif(item->>'category_id','')::uuid;due:=(item->>'due_date')::date;due_time:=coalesce(item->>'due_time','');
        if category is not null and not exists(select 1 from public.categories where id=category and user_id=owner_id) then raise exception 'Category changed';end if;
        subcategory:=nullif(item->>'subcategory_id','')::uuid;
        if subcategory is not null and (category is null or not exists(
            select 1 from public.subcategories where id=subcategory and category_id=category and user_id=owner_id
        )) then raise exception 'Subcategory changed';end if;
        if exists(select 1 from public.tasks where user_id=owner_id and lower(btrim(title))=lower(btrim(item->>'title'))
            and category_id is not distinct from category and due_date=due
            and coalesce(to_char(due_at at time zone due_timezone,'HH24:MI'),'')=due_time) then skipped:=skipped+1;continue;end if;
        insert into public.tasks(user_id,title,description,category_id,subcategory_id,due_date,due_timezone,due_at,priority,completion_reward,failure_penalty)
        values(owner_id,btrim(item->>'title'),nullif(item->>'description',''),category,subcategory,due,p_timezone,
            case when due_time='' then null else (due+due_time::time) at time zone p_timezone end,
            item->>'priority',(item->>'completion_reward')::integer,(item->>'failure_penalty')::integer);
        inserted:=inserted+1;
    end loop;
    insert into public.task_import_batches(id,user_id,imported,duplicates) values(p_batch,owner_id,inserted,skipped);
    return jsonb_build_object('imported',inserted,'duplicates',skipped);
end $$;
revoke all on function merotask_private.import_tasks(uuid,jsonb,text) from public,anon;
grant execute on function merotask_private.import_tasks(uuid,jsonb,text) to authenticated;
