create table public.tasks (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    title text not null check (char_length(btrim(title)) between 1 and 200),
    description text check (char_length(description) <= 10000),
    due_date date not null,
    status text not null default 'pending' check (status in ('pending', 'in_progress', 'completed')),
    created_at timestamptz not null default now(),
    first_started_at timestamptz,
    completed_at timestamptz
);
create index tasks_owner_due_idx on public.tasks(user_id, due_date);
alter table public.tasks enable row level security;
revoke all on public.tasks from anon, authenticated;
grant select on public.tasks to authenticated;
create policy tasks_owner_select on public.tasks for select to authenticated
    using ((select auth.uid()) = user_id);
