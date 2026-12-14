create table public.reports (
    id uuid primary key default gen_random_uuid(),
    user_id uuid not null references auth.users(id) on delete cascade,
    request_id uuid not null,
    type text not null check(type in ('daily','weekly','monthly','loyalty','recurring','custom')),
    title text not null check(char_length(title) between 1 and 100),
    description text not null,
    starts_on date not null,
    ends_on date not null check(ends_on>=starts_on),
    timezone text not null,
    snapshot jsonb not null check(jsonb_typeof(snapshot)='object'),
    created_at timestamptz not null default now(),
    unique(user_id,request_id)
);
create index reports_owner_created_idx on public.reports(user_id,created_at);
alter table public.reports enable row level security;
revoke all on public.reports from anon,authenticated;
grant select,insert on public.reports to authenticated;
create policy reports_select on public.reports for select to authenticated using((select auth.uid())=user_id);
create policy reports_insert on public.reports for insert to authenticated with check((select auth.uid())=user_id);
