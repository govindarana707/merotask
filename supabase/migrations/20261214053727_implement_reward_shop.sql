create table public.rewards (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 120),
    description text not null default '' check (char_length(description)<=300),
    category text not null,
    price integer not null check (price between 1 and 10000000),
    status text not null default 'available' check (status in ('available','archived')),
    image_key uuid,
    revision integer not null default 0,
    created_at timestamptz not null default now()
);
create index rewards_owner_idx on public.rewards(user_id);
alter table public.rewards enable row level security;
revoke all on public.rewards from anon,authenticated;
grant select,insert,update on public.rewards to authenticated;
create policy rewards_select on public.rewards for select to authenticated using ((select auth.uid())=user_id);
create policy rewards_insert on public.rewards for insert to authenticated with check ((select auth.uid())=user_id);
create policy rewards_update on public.rewards for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);

create table public.redemptions (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    reward_id uuid references public.rewards(id) on delete set null,
    request_id uuid not null,
    reward_name text not null,
    image_key uuid,
    points_spent integer not null check (points_spent>0),
    usage_status text not null default 'available' check (usage_status in ('available','used')),
    redeemed_at timestamptz not null default now(),
    used_at timestamptz,
    unique(user_id,request_id)
);
create index redemptions_owner_idx on public.redemptions(user_id,redeemed_at);
alter table public.redemptions enable row level security;
revoke all on public.redemptions from anon,authenticated;
grant select on public.redemptions to authenticated;
create policy redemptions_select on public.redemptions for select to authenticated using ((select auth.uid())=user_id);

alter table public.loyalty_transactions drop constraint loyalty_transactions_kind_check;
alter table public.loyalty_transactions drop constraint loyalty_transactions_check;
alter table public.loyalty_transactions add constraint loyalty_kind_check check(kind in ('reward','penalty','redemption'));
alter table public.loyalty_transactions add constraint loyalty_points_check check((kind='reward' and points>=0) or (kind in ('penalty','redemption') and points<=0));

create function merotask_private.redeem_reward(p_reward uuid,p_request uuid,p_price integer,p_revision integer) returns uuid
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();r public.rewards;prior public.redemptions;redemption_id uuid;balance bigint;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501';end if;
    perform pg_advisory_xact_lock(hashtextextended(owner_id::text,0));
    select * into prior from public.redemptions where user_id=owner_id and request_id=p_request;
    if found then
        if prior.reward_id<>p_reward then raise exception 'Request already used';end if;
        return prior.id;
    end if;
    select * into r from public.rewards where id=p_reward and user_id=owner_id and status='available' for share;
    if not found then raise exception 'Reward unavailable';end if;
    if r.price<>p_price or r.revision<>p_revision then raise exception 'Reward changed';end if;
    perform merotask_private.sync_loyalty();
    select coalesce(sum(points),0) into balance from public.loyalty_transactions where user_id=owner_id;
    if balance<r.price then raise exception 'Insufficient points';end if;
    insert into public.redemptions(user_id,reward_id,request_id,reward_name,image_key,points_spent)
    values(owner_id,r.id,p_request,r.name,r.image_key,r.price) returning id into redemption_id;
    insert into public.loyalty_transactions(user_id,task_id,task_name,kind,points)
    values(owner_id,redemption_id,r.name,'redemption',-r.price);
    return redemption_id;
end $$;
revoke all on function merotask_private.redeem_reward(uuid,uuid,integer,integer) from public,anon;
grant execute on function merotask_private.redeem_reward(uuid,uuid,integer,integer) to authenticated;
create function public.redeem_reward(p_reward uuid,p_request uuid,p_price integer,p_revision integer) returns uuid language sql security invoker set search_path='' as $$
    select merotask_private.redeem_reward(p_reward,p_request,p_price,p_revision);
$$;
revoke all on function public.redeem_reward(uuid,uuid,integer,integer) from public,anon;
grant execute on function public.redeem_reward(uuid,uuid,integer,integer) to authenticated;

create function merotask_private.use_redemption(p_id uuid) returns uuid
language plpgsql security definer set search_path='' as $$
declare owner_id uuid:=auth.uid();result uuid;
begin
    if owner_id is null then raise exception 'Authentication required' using errcode='42501';end if;
    update public.redemptions set usage_status='used',used_at=coalesce(used_at,now()) where id=p_id and user_id=owner_id returning id into result;
    if result is null then raise exception 'Redemption unavailable';end if;
    return result;
end $$;
revoke all on function merotask_private.use_redemption(uuid) from public,anon;
grant execute on function merotask_private.use_redemption(uuid) to authenticated;
create function public.use_redemption(p_id uuid) returns uuid language sql security invoker set search_path='' as $$
    select merotask_private.use_redemption(p_id);
$$;
revoke all on function public.use_redemption(uuid) from public,anon;
grant execute on function public.use_redemption(uuid) to authenticated;
