create schema if not exists merotask_private;
revoke all on schema merotask_private from public,anon;
grant usage on schema merotask_private to authenticated;

create table public.loyalty_transactions (
    id bigint generated always as identity primary key,
    user_id uuid not null references auth.users(id) on delete cascade,
    task_id uuid not null,
    task_name text not null,
    kind text not null check (kind in ('reward','penalty')),
    points bigint not null check ((kind='reward' and points>=0) or (kind='penalty' and points<=0)),
    created_at timestamptz not null default now(),
    unique(user_id,task_id,kind)
);
create index loyalty_owner_order_idx on public.loyalty_transactions(user_id,id);
alter table public.loyalty_transactions enable row level security;
revoke all on public.loyalty_transactions from anon,authenticated;
grant select on public.loyalty_transactions to authenticated;
create policy loyalty_owner_select on public.loyalty_transactions for select to authenticated using ((select auth.uid())=user_id);

create function merotask_private.task_points() returns trigger
language plpgsql security definer set search_path='' as $$
declare owner_id uuid; local_today date := (now() at time zone 'Asia/Kathmandu')::date;
begin
    owner_id := case when TG_OP='INSERT' then NEW.user_id else OLD.user_id end;
    if TG_OP='DELETE' and not exists(select 1 from auth.users where id=owner_id) then return OLD; end if;
    if auth.uid() is null or auth.uid()<>owner_id then raise exception 'Verified ownership required' using errcode='42501'; end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    if TG_OP='INSERT' then
        NEW.status:='pending'; NEW.created_at:=now(); NEW.first_started_at:=null; NEW.completed_at:=null; NEW.revision:=0;
        return NEW;
    end if;
    if OLD.status<>'completed' and OLD.due_date<local_today then
        insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
        values(owner_id,OLD.id,OLD.title,'penalty',-OLD.failure_penalty) on conflict(user_id,task_id,kind) do nothing;
    end if;
    if TG_OP='DELETE' then return OLD; end if;
    if NEW.user_id<>owner_id or NEW.id<>OLD.id then raise exception 'Task ownership cannot change' using errcode='42501'; end if;
    NEW.created_at:=OLD.created_at;
    NEW.first_started_at:=OLD.first_started_at;
    NEW.completed_at:=OLD.completed_at;
    if NEW.status<>OLD.status then
        NEW.completed_at:=case when NEW.status='completed' then now() else null end;
        if NEW.status='in_progress' and NEW.first_started_at is null then NEW.first_started_at:=now(); end if;
        if NEW.status='completed' and NEW.due_date>=local_today then
            insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
            values(owner_id,NEW.id,NEW.title,'reward',NEW.completion_reward) on conflict(user_id,task_id,kind) do nothing;
        end if;
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.task_points() from public,anon,authenticated;
create trigger tasks_points before insert or update or delete on public.tasks
    for each row execute function merotask_private.task_points();

create function merotask_private.sync_loyalty() returns void
language plpgsql security definer set search_path='' as $$
declare owner_id uuid := auth.uid();
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501'; end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
    select user_id,id,title,'penalty',-failure_penalty from public.tasks
    where user_id=owner_id and status<>'completed' and due_date<(now() at time zone 'Asia/Kathmandu')::date
    on conflict(user_id,task_id,kind) do nothing;
end $$;
revoke all on function merotask_private.sync_loyalty() from public,anon;
grant execute on function merotask_private.sync_loyalty() to authenticated;
create function public.sync_loyalty() returns void language sql security invoker set search_path='' as $$
    select merotask_private.sync_loyalty();
$$;
revoke all on function public.sync_loyalty() from public,anon;
grant execute on function public.sync_loyalty() to authenticated;
