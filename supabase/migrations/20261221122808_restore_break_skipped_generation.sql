-- Forward correction only: no task, ledger, history, or existing cursor is rewritten.
alter table public.routines add column break_retry_date date;
alter table public.routines add column break_retry_revision integer;
comment on column public.routines.break_retry_date is 'Current-day occurrence skipped by Break Mode; retry only with the captured routine revision.';

create or replace function public.generate_routine(p_id uuid,p_revision integer,p_dates date[],p_through date,p_timezone text)
returns integer language plpgsql security invoker set search_path='' as $$
declare r public.routines; d date; inserted integer; total integer:=0; owner_id uuid:=auth.uid(); today date; retry_day date; deadline timestamptz;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501'; end if;
    if p_timezone<>coalesce((select timezone from public.user_settings where user_id=owner_id),'Asia/Kathmandu')
        or p_through>(now() at time zone p_timezone)::date then raise exception 'Invalid generation timezone or date'; end if;
    today:=(now() at time zone p_timezone)::date;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    select * into r from public.routines where id=p_id and user_id=owner_id for update;
    if not found or r.revision<>p_revision then return 0; end if;
    if r.active then
        foreach d in array p_dates loop
            if d>p_through or d<(r.config->>'startDate')::date or (r.cursor_date is not null and d<=r.cursor_date and not coalesce((d=today and r.break_retry_date=d and r.break_retry_revision=r.revision),false)) then continue; end if;
            if r.config->>'endCondition'='on_date' and d>(r.config->>'endDate')::date then continue; end if;
            deadline:=case when nullif(r.config->>'dueTime','') is null then null
                else (d+(r.config->>'dueTime')::time) at time zone p_timezone end;
            if merotask_private.covering_break(owner_id,d,deadline,p_timezone) is not null then
                -- Only today's unexpired occurrence is retryable; historical dates stay consumed.
                if d<>today or (deadline is not null and deadline<now())
                    or merotask_private.protecting_break(owner_id,d,deadline,p_timezone) is not null then
                    if d=today and (deadline is null or deadline>=now())
                        and not exists(select 1 from public.tasks where user_id=owner_id and source_routine_id=r.id and scheduled_date=d)
                        then retry_day:=d;end if;
                    continue;
                end if;
            end if;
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
    update public.routines set generated_count=generated_count+total,cursor_date=greatest(cursor_date,p_through),
        break_retry_date=retry_day,break_retry_revision=case when retry_day is not null then r.revision end
    where id=r.id and user_id=owner_id;
    return total;
end $$;
revoke all on function public.generate_routine(uuid,integer,date[],date,text) from public,anon;
grant execute on function public.generate_routine(uuid,integer,date[],date,text) to authenticated;

create or replace function merotask_private.task_points() returns trigger
language plpgsql security definer set search_path='' as $$
declare owner_id uuid; event_overdue boolean;
begin
    owner_id:=case when TG_OP='INSERT' then NEW.user_id else OLD.user_id end;
    if TG_OP='DELETE' and not exists(select 1 from auth.users where id=owner_id) then return OLD; end if;
    if auth.uid() is null or auth.uid()<>owner_id then raise exception 'Verified ownership required' using errcode='42501'; end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    if TG_OP='INSERT' then
        NEW.status:='pending';NEW.created_at:=now();NEW.first_started_at:=null;NEW.completed_at:=null;NEW.revision:=0;
        NEW.due_timezone:=coalesce((select timezone from public.user_settings where user_id=owner_id),'Asia/Kathmandu');
        NEW.break_id:=null;
        if NEW.source_routine_id is not null then
            NEW.break_id:=case when NEW.scheduled_date=(now() at time zone NEW.due_timezone)::date
                and (NEW.due_at is null or NEW.due_at>=now())
                then merotask_private.protecting_break(owner_id,NEW.scheduled_date,NEW.due_at,NEW.due_timezone)
                else merotask_private.covering_break(owner_id,coalesce(NEW.scheduled_date,NEW.due_date),NEW.due_at,NEW.due_timezone) end;
            if NEW.break_id is not null then NEW.status:='suspended';end if;
        end if;
        return NEW;
    end if;
    event_overdue:=case when OLD.due_at is not null then OLD.due_at<now() else OLD.due_date<(now() at time zone OLD.due_timezone)::date end;
    if OLD.status not in ('completed','suspended') and event_overdue and (OLD.source_routine_id is null or merotask_private.protecting_break(owner_id,coalesce(OLD.scheduled_date,OLD.due_date),OLD.due_at,OLD.due_timezone) is null) then
        insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
        values(owner_id,OLD.id,OLD.title,'penalty',-OLD.failure_penalty) on conflict(user_id,task_id,kind) do nothing;
    end if;
    if TG_OP='DELETE' then return OLD; end if;
    if NEW.user_id<>owner_id or NEW.id<>OLD.id then raise exception 'Task ownership cannot change' using errcode='42501'; end if;
    NEW.created_at:=OLD.created_at;NEW.first_started_at:=OLD.first_started_at;NEW.completed_at:=OLD.completed_at;
    NEW.source_routine_id:=OLD.source_routine_id;NEW.recurrence_label:=OLD.recurrence_label;NEW.scheduled_date:=OLD.scheduled_date;NEW.due_timezone:=OLD.due_timezone;
    if NEW.due_date<>OLD.due_date and OLD.due_at is not null then
        NEW.due_at:=(NEW.due_date+(OLD.due_at at time zone OLD.due_timezone)::time) at time zone OLD.due_timezone;
    end if;
    if NEW.status<>OLD.status then
        NEW.completed_at:=case when NEW.status='completed' then now() else null end;
        if NEW.status='in_progress' and NEW.first_started_at is null then NEW.first_started_at:=now(); end if;
        event_overdue:=case when NEW.due_at is not null then NEW.due_at<now() else NEW.due_date<(now() at time zone NEW.due_timezone)::date end;
        if NEW.status='completed' and not event_overdue and (NEW.source_routine_id is null or merotask_private.protecting_break(owner_id,coalesce(NEW.scheduled_date,NEW.due_date),NEW.due_at,NEW.due_timezone) is null) then
            insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
            values(owner_id,NEW.id,NEW.title,'reward',NEW.completion_reward) on conflict(user_id,task_id,kind) do nothing;
        end if;
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.task_points() from public,anon,authenticated;
