-- Local-only rollback test. Run auth-workflow-test.ps1 twice on a fresh stack first.
begin;
do $$
declare owners uuid[];
begin
    select array_agg(id) into owners from (
        select id from auth.users where email like 'workflow-%@example.com' order by created_at limit 2
    ) u;
    if coalesce(array_length(owners, 1), 0) < 2 then raise exception 'Two local workflow accounts required'; end if;
    perform set_config('merotask.test.owner_a', owners[1]::text, true);
    perform set_config('merotask.test.owner_b', owners[2]::text, true);
    perform set_config('merotask.test.task', gen_random_uuid()::text, true);
    perform set_config('request.jwt.claim.sub',owners[1]::text,true);
    insert into public.tasks(id,user_id,title,due_date) values
        (current_setting('merotask.test.task')::uuid, owners[1], 'Rollback isolation fixture', current_date);
    if has_table_privilege('anon','public.tasks','SELECT') then raise exception 'Anonymous read grant'; end if;
end $$;
set local role authenticated;
select set_config('request.jwt.claim.sub',current_setting('merotask.test.owner_a'),true) is not null as owner_a_selected;
do $$ begin
    if (select count(*) from public.tasks where id=current_setting('merotask.test.task')::uuid) <> 1 then raise exception 'Owner read denied'; end if;
end $$;
select set_config('request.jwt.claim.sub',current_setting('merotask.test.owner_b'),true) is not null as owner_b_selected;
do $$ begin
    if (select count(*) from public.tasks where id=current_setting('merotask.test.task')::uuid) <> 0 then raise exception 'Cross-user exposure'; end if;
end $$;
rollback;
