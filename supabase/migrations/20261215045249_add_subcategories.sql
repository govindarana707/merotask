-- Two fixed levels: subcategories can reference categories only.
create table public.subcategories (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    category_id uuid not null,
    name text not null check (name = btrim(name) and char_length(name) between 1 and 60),
    created_at timestamptz not null default now(),
    unique(user_id,category_id,id),
    foreign key(user_id,category_id) references public.categories(user_id,id) on delete no action
);
create unique index subcategories_parent_name_idx on public.subcategories(user_id,category_id,lower(regexp_replace(name,'\s+',' ','g')));
alter table public.subcategories enable row level security;
revoke all on public.subcategories from public,anon,authenticated;
grant select,delete on public.subcategories to authenticated;
grant insert(user_id,category_id,name),update(name) on public.subcategories to authenticated;
create policy subcategories_select on public.subcategories for select to authenticated using ((select auth.uid())=user_id);
create policy subcategories_insert on public.subcategories for insert to authenticated with check ((select auth.uid())=user_id);
create policy subcategories_update on public.subcategories for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);
create policy subcategories_delete on public.subcategories for delete to authenticated using ((select auth.uid())=user_id);

-- References are reserved for later integration. Existing records remain unchanged.
-- Composite keys enforce ownership and the selected parent; NO ACTION blocks deleting in-use children.
alter table public.tasks add column subcategory_id uuid;
alter table public.tasks add constraint tasks_subcategory_parent_required check (subcategory_id is null or category_id is not null);
alter table public.tasks add constraint tasks_owned_subcategory_fk foreign key(user_id,category_id,subcategory_id)
    references public.subcategories(user_id,category_id,id) on delete no action;
create index tasks_owner_subcategory_idx on public.tasks(user_id,category_id,subcategory_id) where subcategory_id is not null;
alter table public.routines add column subcategory_id uuid;
alter table public.routines add constraint routines_subcategory_parent_required check (subcategory_id is null or category_id is not null);
alter table public.routines add constraint routines_owned_subcategory_fk foreign key(user_id,category_id,subcategory_id)
    references public.subcategories(user_id,category_id,id) on delete no action;
create index routines_owner_subcategory_idx on public.routines(user_id,category_id,subcategory_id) where subcategory_id is not null;
