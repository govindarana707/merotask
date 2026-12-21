-- Run in the local database only; fixtures and repair are rolled back by the runner.
begin;
insert into auth.users(id,email) values('5d82dd5e-029f-4dfc-b726-1bb54769f8c2','four-routine-repair@example.invalid');
insert into public.break_periods(user_id,starts_at,resumed_at,timezone)
values('5d82dd5e-029f-4dfc-b726-1bb54769f8c2',now()-interval '2 hours',now()-interval '1 hour','Asia/Kathmandu');
insert into public.routines(id,user_id,config,cursor_date,generated_count,revision)
select id,'5d82dd5e-029f-4dfc-b726-1bb54769f8c2',jsonb_build_object('name','Reviewed repair fixture','frequency','daily','startDate','2026-12-15','dueTime','','endCondition','never','priority','medium','completionReward',10,'failurePenalty',10),date '2026-12-21',6,revision
from (values('d23cf43e-d0ec-452f-bb08-2bab01f2be91'::uuid,0),('604e15c0-052b-44b1-98a2-7991345de0bf'::uuid,0),('50de9a2b-df6b-463e-94eb-b5d9d5d62781'::uuid,1),('cd8b5413-2847-41ba-b33f-0262e07985ad'::uuid,4)) t(id,revision);
-- Runner inserts the unchanged repair body here, omitting its transaction boundaries.
