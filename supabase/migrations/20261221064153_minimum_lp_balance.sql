-- Constraint DDL holds the ledger's exclusive lock through this atomic migration.
-- Append the approved legacy correction before installing the per-owner insert guard;
-- no old entry is updated/deleted and concurrent writers cannot race this correction.
alter table public.loyalty_transactions drop constraint loyalty_kind_check;
alter table public.loyalty_transactions drop constraint loyalty_points_check;
alter table public.loyalty_transactions add constraint loyalty_kind_check check(kind in ('reward','penalty','redemption','adjustment'));
alter table public.loyalty_transactions add constraint loyalty_points_check check(
    (kind in ('reward','adjustment') and points>=0) or (kind in ('penalty','redemption') and points<=0));

-- Existing owner UUID is a deterministic audit reference, not a new task.
-- The existing unique (user_id,task_id,kind) key makes this adjustment one-time.
insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
select user_id,user_id,'Minimum LP balance adjustment (floor -100)','adjustment',-100-sum(points)
from public.loyalty_transactions group by user_id having sum(points)<-100
on conflict(user_id,task_id,kind) do nothing;

create function merotask_private.guard_loyalty_floor() returns trigger
language plpgsql security definer set search_path='' as $$
declare balance numeric;
begin
    -- Ordinary Supabase requests use READ COMMITTED. A fixed older snapshot must
    -- never reuse pre-lock headroom after another operation for that owner commits.
    if current_setting('transaction_isolation')<>'read committed' then
        raise exception 'LP writes require READ COMMITTED isolation' using errcode='25000';
    end if;
    if auth.uid() is not null and auth.uid()<>NEW.user_id then
        raise exception 'Verified ownership required' using errcode='42501';
    end if;
    -- Shared with task settlement, rewards and Shop redemption. Read after obtaining the lock.
    perform pg_advisory_xact_lock(hashtextextended(NEW.user_id::text,0));
    if exists(select 1 from public.loyalty_transactions where user_id=NEW.user_id and task_id=NEW.task_id and kind=NEW.kind) then
        return null;
    end if;
    select coalesce(sum(points),0) into balance from public.loyalty_transactions where user_id=NEW.user_id;
    if NEW.kind='penalty' then
        -- Keep a zero-point ledger row: a capped penalty is settled, not deferred debt.
        NEW.points:=greatest(NEW.points,-greatest(balance+100,0));
    end if;
    if NEW.points<0 and balance+NEW.points<-100 then
        raise exception 'Minimum LP balance is -100' using errcode='23514';
    end if;
    return NEW;
end $$;
revoke all on function merotask_private.guard_loyalty_floor() from public,anon,authenticated;
create trigger loyalty_floor before insert on public.loyalty_transactions
    for each row execute function merotask_private.guard_loyalty_floor();

create function merotask_private.guard_loyalty_history() returns trigger
language plpgsql security definer set search_path='' as $$
begin
    -- Retain the existing account-deletion cascade, but never rewrite a live owner's ledger.
    if TG_OP='DELETE' and not exists(select 1 from auth.users where id=OLD.user_id) then return OLD;end if;
    raise exception 'LP transaction history is append-only' using errcode='42501';
end $$;
revoke all on function merotask_private.guard_loyalty_history() from public,anon,authenticated;
create trigger loyalty_history before update or delete on public.loyalty_transactions
    for each row execute function merotask_private.guard_loyalty_history();
