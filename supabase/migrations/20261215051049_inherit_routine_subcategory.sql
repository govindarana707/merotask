-- Copy the routine subcategory only into newly generated occurrences.
create or replace function public.generate_routine(p_id uuid,p_revision integer,p_dates date[],p_through date,p_timezone text)
returns integer language plpgsql security invoker set search_path='' as $$
declare r public.routines; d date; inserted integer; total integer:=0; owner_id uuid:=auth.uid();
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501'; end if;
    if p_timezone<>coalesce((select timezone from public.user_settings where user_id=owner_id),'Asia/Kathmandu')
        or p_through>(now() at time zone p_timezone)::date then raise exception 'Invalid generation timezone or date'; end if;
    select * into r from public.routines where id=p_id and user_id=owner_id for update;
    if not found or r.revision<>p_revision then return 0; end if;
    if r.active then
        foreach d in array p_dates loop
            if d>p_through or d<(r.config->>'startDate')::date or (r.cursor_date is not null and d<=r.cursor_date) then continue; end if;
            if r.config->>'endCondition'='on_date' and d>(r.config->>'endDate')::date then continue; end if;
            if r.config->>'endCondition'='after_occurrences' and r.generated_count+total>=(r.config->>'occurrenceCount')::integer then exit; end if;
            insert into public.tasks(user_id,title,description,due_date,category_id,subcategory_id,priority,completion_reward,failure_penalty,
                source_routine_id,recurrence_label,scheduled_date,due_timezone,due_at)
            values(owner_id,r.config->>'name',nullif(r.config->>'description',''),d,r.category_id,r.subcategory_id,lower(r.config->>'priority'),
                (r.config->>'completionReward')::integer,(r.config->>'failurePenalty')::integer,r.id,initcap(r.config->>'frequency'),d,p_timezone,
                case when nullif(r.config->>'dueTime','') is null then null else (d+(r.config->>'dueTime')::time) at time zone p_timezone end)
            on conflict(user_id,source_routine_id,scheduled_date) do nothing;
            get diagnostics inserted=row_count; total:=total+inserted;
        end loop;
    end if;
    update public.routines set generated_count=generated_count+total,cursor_date=greatest(cursor_date,p_through)
    where id=r.id and user_id=owner_id;
    return total;
end $$;
revoke all on function public.generate_routine(uuid,integer,date[],date,text) from public,anon;
grant execute on function public.generate_routine(uuid,integer,date[],date,text) to authenticated;
