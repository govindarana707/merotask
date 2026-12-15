-- Run in a transaction after add_subcategories; fixtures are rolled back by the runner.
insert into auth.users(id,email) values
 ('a1111111-1111-4111-8111-111111111111','subcategory-a@example.invalid'),
 ('b1111111-1111-4111-8111-111111111111','subcategory-b@example.invalid');
insert into public.categories(id,user_id,name,icon) values
 ('c1111111-1111-4111-8111-111111111111','a1111111-1111-4111-8111-111111111111','Parent A','layers'),
 ('c2222222-2222-4222-8222-222222222222','a1111111-1111-4111-8111-111111111111','Parent A2','layers'),
 ('c3333333-3333-4333-8333-333333333333','b1111111-1111-4111-8111-111111111111','Parent B','layers');
set local role authenticated;
select set_config('request.jwt.claim.sub','a1111111-1111-4111-8111-111111111111',true);
insert into public.subcategories(user_id,category_id,name) values
 ('a1111111-1111-4111-8111-111111111111','c1111111-1111-4111-8111-111111111111','Reading'),
 ('a1111111-1111-4111-8111-111111111111','c2222222-2222-4222-8222-222222222222','Reading');
do $$ begin
 begin
  insert into public.subcategories(user_id,category_id,name) values ('a1111111-1111-4111-8111-111111111111','c1111111-1111-4111-8111-111111111111','READING');
  raise exception 'Duplicate allowed';
 exception when unique_violation then null; end;
 begin
  insert into public.subcategories(user_id,category_id,name) values ('a1111111-1111-4111-8111-111111111111','c3333333-3333-4333-8333-333333333333','Cross owner');
  raise exception 'Cross-owner parent allowed';
 exception when foreign_key_violation then null; end;
 begin
  insert into public.subcategories(user_id,category_id,name) values ('b1111111-1111-4111-8111-111111111111','c3333333-3333-4333-8333-333333333333','Forged owner');
  raise exception 'Forged owner allowed';
 exception when insufficient_privilege then null; end;
 begin
  update public.subcategories set user_id='b1111111-1111-4111-8111-111111111111';
  raise exception 'Owner reassignment allowed';
 exception when insufficient_privilege then null; end;
 begin
  update public.subcategories set category_id='c2222222-2222-4222-8222-222222222222';
  raise exception 'Parent reassignment allowed';
 exception when insufficient_privilege then null; end;
 update public.subcategories set name='Books' where category_id='c1111111-1111-4111-8111-111111111111';
 if not found then raise exception 'Owner edit failed'; end if;
end $$;
select set_config('request.jwt.claim.sub','b1111111-1111-4111-8111-111111111111',true);
do $$ begin
 if exists(select 1 from public.subcategories) then raise exception 'Cross-owner select'; end if;
 update public.subcategories set name='Stolen';
 if found then raise exception 'Cross-owner update'; end if;
 delete from public.subcategories;
 if found then raise exception 'Cross-owner delete'; end if;
end $$;
reset role;
select set_config('request.jwt.claim.sub','a1111111-1111-4111-8111-111111111111',true);
insert into public.tasks(user_id,title,due_date,category_id,subcategory_id)
 select user_id,'Subcategory task',current_date,category_id,id from public.subcategories where name='Books';
insert into public.routines(user_id,category_id,subcategory_id,config)
 select user_id,category_id,id,'{}'::jsonb from public.subcategories where name='Reading';
set local role authenticated;
select set_config('request.jwt.claim.sub','a1111111-1111-4111-8111-111111111111',true);
do $$ begin
 begin
  delete from public.subcategories where name='Books'; raise exception 'Task reference deletion allowed';
 exception when foreign_key_violation then null; end;
 begin
  delete from public.subcategories where name='Reading'; raise exception 'Routine reference deletion allowed';
 exception when foreign_key_violation then null; end;
 begin
  delete from public.categories where id='c1111111-1111-4111-8111-111111111111'; raise exception 'Parent deletion allowed';
 exception when foreign_key_violation or check_violation then null; end;
 insert into public.subcategories(user_id,category_id,name) values ('a1111111-1111-4111-8111-111111111111','c1111111-1111-4111-8111-111111111111','Unused');
 delete from public.subcategories where name='Unused';
 if not found then raise exception 'Owner delete failed'; end if;
end $$;
reset role;
do $$ begin
 begin
  update public.tasks set category_id='c2222222-2222-4222-8222-222222222222' where title='Subcategory task' and user_id='a1111111-1111-4111-8111-111111111111';
  raise exception 'Mismatched parent allowed';
 exception when foreign_key_violation then null; end;
 begin
  update public.tasks set category_id=null where title='Subcategory task' and user_id='a1111111-1111-4111-8111-111111111111';
  raise exception 'Missing parent allowed';
 exception when check_violation then null; end;
end $$;
set local role anon;
do $$ begin
 begin perform * from public.subcategories; raise exception 'Anonymous select allowed'; exception when insufficient_privilege then null; end;
 begin insert into public.subcategories(name) values('Anonymous'); raise exception 'Anonymous insert allowed'; exception when insufficient_privilege then null; end;
 begin update public.subcategories set name='Anonymous'; raise exception 'Anonymous update allowed'; exception when insufficient_privilege then null; end;
 begin delete from public.subcategories; raise exception 'Anonymous delete allowed'; exception when insufficient_privilege then null; end;
end $$;
reset role;
select 'Subcategory ownership, CRUD, uniqueness and reference guards passed.' as result;
