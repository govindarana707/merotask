create table public.categories (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 60),
    icon text not null check (icon in ('book-open','dumbbell','sprout','briefcase','wallet','home','user','layers')),
    created_at timestamptz not null default now(),
    unique(user_id,id)
);
create unique index categories_owner_name_idx on public.categories(user_id,lower(name));
alter table public.categories enable row level security;
revoke all on public.categories from anon,authenticated;
grant select,insert,update,delete on public.categories to authenticated;
create policy categories_select on public.categories for select to authenticated using ((select auth.uid())=user_id);
create policy categories_insert on public.categories for insert to authenticated with check ((select auth.uid())=user_id);
create policy categories_update on public.categories for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);
create policy categories_delete on public.categories for delete to authenticated using ((select auth.uid())=user_id);
alter table public.tasks add column category_id uuid;
alter table public.tasks add constraint tasks_owned_category_fk foreign key (user_id,category_id)
    references public.categories(user_id,id) on delete set null (category_id);
create index tasks_owner_category_idx on public.tasks(user_id,category_id);
