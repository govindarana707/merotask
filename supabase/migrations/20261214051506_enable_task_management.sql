alter table public.tasks
    add column priority text not null default 'medium' check (priority in ('low','medium','high')),
    add column completion_reward integer not null default 0 check (completion_reward between 0 and 10000000),
    add column failure_penalty integer not null default 0 check (failure_penalty between 0 and 10000000),
    add column revision integer not null default 0;
grant insert,update,delete on public.tasks to authenticated;
create policy tasks_owner_insert on public.tasks for insert to authenticated with check ((select auth.uid())=user_id);
create policy tasks_owner_update on public.tasks for update to authenticated using ((select auth.uid())=user_id) with check ((select auth.uid())=user_id);
create policy tasks_owner_delete on public.tasks for delete to authenticated using ((select auth.uid())=user_id);
