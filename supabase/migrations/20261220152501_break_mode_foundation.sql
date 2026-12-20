create table public.break_periods (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    starts_at timestamptz not null,
    ends_at timestamptz,
    timezone text not null check(timezone in ('Asia/Kathmandu','UTC','Asia/Kolkata')),
    reason text check(char_length(reason)<=300),
    resumed_at timestamptz,
    cancelled_at timestamptz,
    created_at timestamptz not null default now(),
    unique(user_id,id),
    check(ends_at is null or ends_at>starts_at),
    check(resumed_at is null or resumed_at>=starts_at),
    check(resumed_at is null or cancelled_at is null)
);
create index break_periods_owner_start_idx on public.break_periods(user_id,starts_at);
alter table public.break_periods enable row level security;
revoke all on public.break_periods from public,anon,authenticated;
grant select on public.break_periods to authenticated;
create policy break_periods_select on public.break_periods for select to authenticated using((select auth.uid())=user_id);
alter table public.tasks add column break_id uuid;
alter table public.tasks add constraint tasks_owned_break_fk foreign key(user_id,break_id) references public.break_periods(user_id,id);
create index tasks_owner_break_idx on public.tasks(user_id,break_id) where break_id is not null;
alter table public.tasks drop constraint tasks_status_check;
alter table public.tasks add constraint tasks_status_check check(status in ('pending','in_progress','completed','missed','suspended'));

-- A break covers overlapping local scheduled dates, but never a deadline already expired when it started.
-- Closed periods remain authoritative, so delayed sync cannot create a paused-period backlog.
create function merotask_private.covering_break(p_owner uuid,p_date date,p_due_at timestamptz,p_timezone text) returns uuid
language sql stable security invoker set search_path='' as $$
 select id from public.break_periods
 where user_id=p_owner and p_owner=(select auth.uid()) and cancelled_at is null and starts_at<=now()
   and starts_at<((p_date+1)::timestamp at time zone p_timezone)
   and coalesce(least(ends_at,resumed_at),'infinity'::timestamptz)>(p_date::timestamp at time zone p_timezone)
   and (p_due_at is null or starts_at<=p_due_at)
 order by starts_at,id limit 1;
$$;
revoke all on function merotask_private.covering_break(uuid,date,timestamptz,text) from public,anon;
grant execute on function merotask_private.covering_break(uuid,date,timestamptz,text) to authenticated;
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
            NEW.break_id:=merotask_private.covering_break(owner_id,coalesce(NEW.scheduled_date,NEW.due_date),NEW.due_at,NEW.due_timezone);
            if NEW.break_id is not null then NEW.status:='suspended';end if;
        end if;
        return NEW;
    end if;
    event_overdue:=case when OLD.due_at is not null then OLD.due_at<now() else OLD.due_date<(now() at time zone OLD.due_timezone)::date end;
    if OLD.status not in ('completed','suspended') and event_overdue and (OLD.source_routine_id is null or merotask_private.covering_break(owner_id,coalesce(OLD.scheduled_date,OLD.due_date),OLD.due_at,OLD.due_timezone) is null) then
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
        if NEW.status='completed' and not event_overdue and (NEW.source_routine_id is null or merotask_private.covering_break(owner_id,coalesce(NEW.scheduled_date,NEW.due_date),NEW.due_at,NEW.due_timezone) is null) then
            insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
            values(owner_id,NEW.id,NEW.title,'reward',NEW.completion_reward) on conflict(user_id,task_id,kind) do nothing;
        end if;
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.task_points() from public,anon,authenticated;

create or replace function merotask_private.guard_missed_habit() returns trigger
language plpgsql security invoker set search_path='' as $$
declare expired boolean;covered uuid;
begin
    NEW.break_id:=OLD.break_id;
    if OLD.source_routine_id is not null then
        covered:=merotask_private.covering_break(OLD.user_id,coalesce(OLD.scheduled_date,OLD.due_date),OLD.due_at,OLD.due_timezone);
    end if;
    if OLD.status='suspended' or (OLD.status in ('pending','in_progress') and covered is not null) then
        if NEW.status<>'suspended' then raise exception 'Suspended habits cannot be completed or reopened' using errcode='23514';end if;
        NEW.break_id:=coalesce(OLD.break_id,covered);
        return NEW;
    end if;
    if NEW.status='suspended' then raise exception 'Only break-covered habits can be suspended' using errcode='23514';end if;
    if OLD.status='completed' and covered is not null and NEW.status<>'completed' then
        raise exception 'Completed habit history cannot change during a break' using errcode='23514';
    end if;
    expired:=OLD.source_routine_id is not null and OLD.status<>'completed' and
        case when OLD.due_at is not null then OLD.due_at<now() else OLD.due_date<(now() at time zone OLD.due_timezone)::date end;
    if (OLD.status='missed' or expired) and NEW.status<>'missed' then
        raise exception 'Expired recurring occurrences cannot be completed or reopened' using errcode='23514';
    end if;
    if NEW.status='missed' and OLD.status<>'missed' and not expired then
        raise exception 'Only expired recurring occurrences can be missed' using errcode='23514';
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.guard_missed_habit() from public,anon,authenticated;
create or replace function merotask_private.sync_loyalty() returns void
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501'; end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    update public.tasks set status='suspended',revision=revision+1,
        break_id=merotask_private.covering_break(owner_id,coalesce(scheduled_date,due_date),due_at,due_timezone)
    where user_id=owner_id and source_routine_id is not null and status in ('pending','in_progress')
        and merotask_private.covering_break(owner_id,coalesce(scheduled_date,due_date),due_at,due_timezone) is not null;
    insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
    select user_id,id,title,'penalty',-failure_penalty from public.tasks where user_id=owner_id and status not in ('completed','suspended')
    and case when due_at is not null then due_at<now() else due_date<(now() at time zone due_timezone)::date end
    on conflict(user_id,task_id,kind) do nothing;
    -- Penalties above settle first; changing lifecycle never reverses or duplicates them.
    update public.tasks set status='missed',revision=revision+1
    where user_id=owner_id and source_routine_id is not null and status in ('pending','in_progress')
        and case when due_at is not null then due_at<now() else due_date<(now() at time zone due_timezone)::date end;
end $$;
revoke all on function merotask_private.sync_loyalty() from public,anon;
grant execute on function merotask_private.sync_loyalty() to authenticated;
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
            if merotask_private.covering_break(owner_id,d,
                case when nullif(r.config->>'dueTime','') is null then null else (d+(r.config->>'dueTime')::time) at time zone p_timezone end,p_timezone) is not null then continue;end if;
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

-- These RPCs serialize with generation/LP settlement and are the only ordinary-user write path.
create function public.create_break(p_mode text,p_start date,p_resume date,p_reason text) returns uuid
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();zone text;start_time timestamptz;end_time timestamptz;new_id uuid;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501';end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    zone:=coalesce((select timezone from public.user_settings where user_id=owner_id),'Asia/Kathmandu');
    if p_mode='immediate' and p_start is null then start_time:=now();
    elsif p_mode='scheduled' and p_start is not null then start_time:=p_start::timestamp at time zone zone;
    else raise exception 'Choose immediate or scheduled start' using errcode='22023';end if;
    end_time:=p_resume::timestamp at time zone zone;
    if start_time<now() or (end_time is not null and end_time<=start_time) or char_length(coalesce(p_reason,''))>300 then
        raise exception 'Invalid break dates or reason' using errcode='22023';end if;
    if exists(select 1 from public.break_periods where user_id=owner_id and cancelled_at is null
        and tstzrange(starts_at,coalesce(least(ends_at,resumed_at),'infinity'::timestamptz),'[)')&&tstzrange(start_time,coalesce(end_time,'infinity'::timestamptz),'[)')) then
        raise exception 'Break periods cannot overlap' using errcode='PT409';end if;
    insert into public.break_periods(user_id,starts_at,ends_at,timezone,reason)
        values(owner_id,start_time,end_time,zone,nullif(btrim(p_reason),'')) returning id into new_id;
    perform merotask_private.sync_loyalty();
    return new_id;
end $$;
revoke all on function public.create_break(text,date,date,text) from public,anon;
grant execute on function public.create_break(text,date,date,text) to authenticated;

create function public.resume_break(p_id uuid) returns uuid
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();period public.break_periods;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501';end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    select * into period from public.break_periods where id=p_id and user_id=owner_id for update;
    if not found then raise exception 'Break not found' using errcode='PT404';end if;
    if period.cancelled_at is not null or period.resumed_at is not null or (period.ends_at is not null and period.ends_at<=now()) then return p_id;end if;
    if period.starts_at>now() then update public.break_periods set cancelled_at=now() where id=p_id and user_id=owner_id;
    else update public.break_periods set resumed_at=now() where id=p_id and user_id=owner_id;end if;
    perform merotask_private.sync_loyalty();
    return p_id;
end $$;
revoke all on function public.resume_break(uuid) from public,anon;
grant execute on function public.resume_break(uuid) to authenticated;
