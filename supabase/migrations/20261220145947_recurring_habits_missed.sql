alter table public.tasks drop constraint tasks_status_check;
alter table public.tasks add constraint tasks_status_check check (status in ('pending','in_progress','completed','missed'));

-- Runs before tasks_points: leave its penalty/reward rules unchanged.
create function merotask_private.guard_missed_habit() returns trigger
language plpgsql security invoker set search_path='' as $$
declare expired boolean;
begin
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
create trigger tasks_habit_lifecycle before update on public.tasks
    for each row execute function merotask_private.guard_missed_habit();

create or replace function merotask_private.sync_loyalty() returns void
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501'; end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
    select user_id,id,title,'penalty',-failure_penalty from public.tasks where user_id=owner_id and status<>'completed'
    and case when due_at is not null then due_at<now() else due_date<(now() at time zone due_timezone)::date end
    on conflict(user_id,task_id,kind) do nothing;
    -- Penalties above settle first; changing lifecycle never reverses or duplicates them.
    update public.tasks set status='missed',revision=revision+1
    where user_id=owner_id and source_routine_id is not null and status in ('pending','in_progress')
        and case when due_at is not null then due_at<now() else due_date<(now() at time zone due_timezone)::date end;
end $$;
revoke all on function merotask_private.sync_loyalty() from public,anon;
grant execute on function merotask_private.sync_loyalty() to authenticated;
