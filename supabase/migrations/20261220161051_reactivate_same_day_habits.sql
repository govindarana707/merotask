-- Keep day-based generation coverage unchanged: skipped dates must never be regenerated.
-- Existing occurrences are protected while a break is active, or if their deadline fell within it.
create function merotask_private.protecting_break(p_owner uuid,p_date date,p_due_at timestamptz,p_timezone text) returns uuid
language sql stable security invoker set search_path='' as $$
 select id from public.break_periods
 where user_id=p_owner and p_owner=(select auth.uid()) and cancelled_at is null and starts_at<=now()
   and starts_at<((p_date+1)::timestamp at time zone p_timezone)
   and coalesce(least(ends_at,resumed_at),'infinity'::timestamptz)>(p_date::timestamp at time zone p_timezone)
   and (p_due_at is null or starts_at<=p_due_at)
   and (coalesce(least(ends_at,resumed_at),'infinity'::timestamptz)>now()
        or coalesce(p_due_at,(p_date+1)::timestamp at time zone p_timezone)<=coalesce(least(ends_at,resumed_at),'infinity'::timestamptz))
 order by starts_at,id limit 1;
$$;
revoke all on function merotask_private.protecting_break(uuid,date,timestamptz,text) from public,anon;
grant execute on function merotask_private.protecting_break(uuid,date,timestamptz,text) to authenticated;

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

create or replace function merotask_private.guard_missed_habit() returns trigger
language plpgsql security invoker set search_path='' as $$
declare expired boolean;covered uuid;
begin
    NEW.break_id:=OLD.break_id;
    if OLD.source_routine_id is not null then
        covered:=merotask_private.protecting_break(OLD.user_id,coalesce(OLD.scheduled_date,OLD.due_date),OLD.due_at,OLD.due_timezone);
    end if;
    -- Only existing, unexpired occurrences scheduled and due today may return to Pending.
    if OLD.status='suspended' and NEW.status='pending' and OLD.source_routine_id is not null
        and OLD.scheduled_date=(now() at time zone OLD.due_timezone)::date
        and OLD.due_date=(now() at time zone OLD.due_timezone)::date
        and (OLD.due_at is null or OLD.due_at>=now()) and covered is null
        and NEW.due_date=OLD.due_date and NEW.due_at is not distinct from OLD.due_at
        and exists(select 1 from public.break_periods b where b.user_id=OLD.user_id and b.id=OLD.break_id
            and b.cancelled_at is null and coalesce(least(b.ends_at,b.resumed_at),'infinity'::timestamptz)<=now()) then
        return NEW;
    end if;
    if OLD.status='suspended' or (OLD.status in ('pending','in_progress') and covered is not null) then
        if NEW.status<>'suspended' then raise exception 'Suspended habits cannot be completed or reopened' using errcode='23514';end if;
        NEW.break_id:=case when OLD.status='suspended' then coalesce(OLD.break_id,covered) else covered end;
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
    -- Manual resume already calls this settlement; automatic expiry uses the same authenticated sync.
    -- Do not insert tasks, rewind cursors, or alter expired/historical Suspended occurrences.
    update public.tasks t set status='pending',revision=revision+1
    where t.user_id=owner_id and t.source_routine_id is not null and t.status='suspended'
        and t.scheduled_date=(now() at time zone t.due_timezone)::date
        and t.due_date=(now() at time zone t.due_timezone)::date
        and (t.due_at is null or t.due_at>=now())
        and merotask_private.protecting_break(owner_id,t.scheduled_date,t.due_at,t.due_timezone) is null
        and exists(select 1 from public.break_periods b where b.user_id=owner_id and b.id=t.break_id
            and b.cancelled_at is null and coalesce(least(b.ends_at,b.resumed_at),'infinity'::timestamptz)<=now());
    update public.tasks set status='suspended',revision=revision+1,
        break_id=merotask_private.protecting_break(owner_id,coalesce(scheduled_date,due_date),due_at,due_timezone)
    where user_id=owner_id and source_routine_id is not null and status in ('pending','in_progress')
        and merotask_private.protecting_break(owner_id,coalesce(scheduled_date,due_date),due_at,due_timezone) is not null;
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
