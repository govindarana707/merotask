create table public.user_settings (
    user_id uuid primary key references auth.users(id) on delete cascade,
    timezone text not null default 'Asia/Kathmandu' check (timezone in ('Asia/Kathmandu','UTC','Asia/Kolkata'))
);
alter table public.user_settings enable row level security;
revoke all on public.user_settings from anon,authenticated;
grant select,insert,update on public.user_settings to authenticated;
create policy settings_select on public.user_settings for select to authenticated using ((select auth.uid())=user_id);
create policy settings_insert on public.user_settings for insert to authenticated with check ((select auth.uid())=user_id);
create policy settings_update on public.user_settings for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);

create table public.routines (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    category_id uuid,
    config jsonb not null check (jsonb_typeof(config)='object'),
    active boolean not null default true,
    cursor_date date,
    generated_count integer not null default 0,
    revision integer not null default 0,
    created_at timestamptz not null default now(),
    foreign key(user_id,category_id) references public.categories(user_id,id) on delete set null(category_id)
);
create index routines_owner_idx on public.routines(user_id);
create index routines_owner_category_idx on public.routines(user_id,category_id);
alter table public.routines enable row level security;
revoke all on public.routines from anon,authenticated;
grant select,insert,update,delete on public.routines to authenticated;
create policy routines_select on public.routines for select to authenticated using ((select auth.uid())=user_id);
create policy routines_insert on public.routines for insert to authenticated with check ((select auth.uid())=user_id);
create policy routines_update on public.routines for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);
create policy routines_delete on public.routines for delete to authenticated using ((select auth.uid())=user_id);
alter table public.tasks
    add column source_routine_id uuid,
    add column recurrence_label text,
    add column scheduled_date date,
    add column due_timezone text not null default 'Asia/Kathmandu',
    add column due_at timestamptz,
    add constraint tasks_occurrence_unique unique(user_id,source_routine_id,scheduled_date);

create function public.generate_routine(p_id uuid,p_revision integer,p_dates date[],p_through date,p_timezone text)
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
            insert into public.tasks(user_id,title,description,due_date,category_id,priority,completion_reward,failure_penalty,
                source_routine_id,recurrence_label,scheduled_date,due_timezone,due_at)
            values(owner_id,r.config->>'name',nullif(r.config->>'description',''),d,r.category_id,lower(r.config->>'priority'),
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
        return NEW;
    end if;
    event_overdue:=case when OLD.due_at is not null then OLD.due_at<now() else OLD.due_date<(now() at time zone OLD.due_timezone)::date end;
    if OLD.status<>'completed' and event_overdue then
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
        if NEW.status='completed' and not event_overdue then
            insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
            values(owner_id,NEW.id,NEW.title,'reward',NEW.completion_reward) on conflict(user_id,task_id,kind) do nothing;
        end if;
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.task_points() from public,anon,authenticated;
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
end $$;
revoke all on function merotask_private.sync_loyalty() from public,anon;
grant execute on function merotask_private.sync_loyalty() to authenticated;
