<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Support/Schedule.php';
use MeroTask\Support\Schedule;
function schedule_assert(bool $value):void {if(!$value)throw new RuntimeException('Schedule test failed.');}
$config=Schedule::validate(['name'=>'Test','frequency'=>'monthly','startDate'=>'2024-01-31','monthDay'=>31]);
schedule_assert(Schedule::dates($config,null,'2024-03-31',0)===['2024-01-31','2024-02-29','2024-03-31']);
$config['startDate']='2025-01-31';
schedule_assert(Schedule::dates($config,null,'2025-03-31',0)===['2025-01-31','2025-02-28','2025-03-31']);
$config['frequency']='custom';$config['intervalUnit']='months';$config['intervalCount']=1;
schedule_assert(Schedule::dates($config,null,'2025-03-31',0)===['2025-01-31','2025-02-28','2025-03-31']);
$config=Schedule::validate(['name'=>'Test','frequency'=>'weekly','startDate'=>'2026-12-07','weekdays'=>[1,3,5]]);
schedule_assert(Schedule::dates($config,null,'2026-12-14',0)===['2026-12-07','2026-12-09','2026-12-11','2026-12-14']);
$config['endCondition']='on_date';$config['endDate']='2026-12-11';
schedule_assert(Schedule::dates($config,null,'2026-12-14',0)===['2026-12-07','2026-12-09','2026-12-11']);
$config=Schedule::validate(['name'=>'Test','frequency'=>'daily','startDate'=>'2026-12-01','endCondition'=>'after_occurrences','occurrenceCount'=>3]);
schedule_assert(Schedule::dates($config,null,'2026-12-14',1)===['2026-12-01','2026-12-02']);
schedule_assert(Schedule::dates($config,'2026-12-10','2026-12-14',2)===['2026-12-11']);
schedule_assert(Schedule::next($config,'2026-12-14','2026-12-14',3)==='');
schedule_assert(!Schedule::date('2025-02-29')&&!Schedule::date("2026-12-14\0"));
echo "Schedule tests passed: monthly/leap clamping with original anchor, custom months, weekdays, end date/count, cursor and invalid dates.\n";
