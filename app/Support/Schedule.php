<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class Schedule
{
    public static function date(mixed $value): bool
    {
        if (!is_string($value)||preg_match('/\A\d{4}-\d{2}-\d{2}\z/D',$value)!==1||substr($value,0,4)<'1900') return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        return $date && $date->format('Y-m-d')===$value;
    }

    public static function validate(array $input): array
    {
        $config=[];
        foreach(['name'=>120,'description'=>500] as $field=>$max) {
            $value=$input[$field]??'';
            if (!is_string($value)||preg_match('/\A.{0,'.$max.'}\z/usD',$value)!==1) throw ApiException::validation([$field=>'Invalid routine text.']);
            $config[$field]=trim($value);
        }
        if ($config['name']==='') throw ApiException::validation(['name'=>'Enter a routine name.']);
        foreach(['frequency'=>['daily','weekly','monthly','custom'],'priority'=>['low','medium','high'],
            'intervalUnit'=>['days','weeks','months'],'endCondition'=>['never','on_date','after_occurrences']] as $field=>$allowed) {
            $value=$input[$field]??$allowed[0];
            if (!is_string($value)||!in_array(strtolower($value),$allowed,true)) throw ApiException::validation([$field=>'Invalid schedule option.']);
            $config[$field]=strtolower($value);
        }
        foreach(['monthDay'=>[1,31,1],'intervalCount'=>[1,999,1],'completionReward'=>[0,1000000,0],
            'failurePenalty'=>[0,1000000,0],'occurrenceCount'=>[1,9999,1]] as $field=>[$min,$max,$default]) {
            $raw=$input[$field]??$default;
            if ($raw==='') $raw=$default;
            $value=filter_var($raw,FILTER_VALIDATE_INT);
            if($value===false||$value<$min||$value>$max)throw ApiException::validation([$field=>'Invalid schedule number.']);
            $config[$field]=$value;
        }
        $config['weekdays']=$input['weekdays']??[];
        if(!is_array($config['weekdays'])||count($config['weekdays'])>7||array_filter($config['weekdays'],static fn($day)=>!is_int($day)||$day<1||$day>7)
            ||($config['frequency']==='weekly' && !$config['weekdays'])) throw ApiException::validation(['weekdays'=>'Choose valid weekdays.']);
        $config['weekdays']=array_values(array_unique($config['weekdays']));
        $config['startDate']=$input['startDate']??null;
        $config['endDate']=$input['endDate']??'';
        if(!self::date($config['startDate'])||($config['endCondition']==='on_date' && (!self::date($config['endDate'])||$config['endDate']<$config['startDate']))) {
            throw ApiException::validation(['startDate'=>'Enter valid start and end dates.']);
        }
        $config['dueTime']=$input['dueTime']??'';
        if(!is_string($config['dueTime'])||($config['dueTime']!==''&&preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D',$config['dueTime'])!==1)) {
            throw ApiException::validation(['dueTime'=>'Enter a valid due time.']);
        }
        return $config;
    }

    public static function matches(array $config,\DateTimeImmutable $date): bool
    {
        $start=new \DateTimeImmutable($config['startDate'],new \DateTimeZone('UTC'));
        if($date<$start)return false;
        $day=(int)$date->format('j');$last=(int)$date->format('t');
        $diff=(int)$start->diff($date)->days;
        return match($config['frequency']) {
            'daily'=>true,
            'weekly'=>in_array((int)$date->format('N'),$config['weekdays'],true),
            'monthly'=>$day===min($config['monthDay'],$last),
            'custom'=>match($config['intervalUnit']) {
                'days'=>$diff%$config['intervalCount']===0,
                'weeks'=>$diff%(7*$config['intervalCount'])===0,
                'months'=>(((int)$date->format('Y')-(int)$start->format('Y'))*12+(int)$date->format('n')-(int)$start->format('n'))%$config['intervalCount']===0
                    && $day===min((int)$start->format('j'),$last),
            },
        };
    }

    public static function dates(array $config,?string $cursor,string $through,int $generated): array
    {
        $from=$config['startDate'];
        if($cursor!==null)$from=max($from,(new \DateTimeImmutable($cursor))->modify('+1 day')->format('Y-m-d'));
        $result=[];
        for($date=new \DateTimeImmutable($from,new \DateTimeZone('UTC'));$date->format('Y-m-d')<=$through;$date=$date->modify('+1 day')) {
            if($config['endCondition']==='on_date'&&$date->format('Y-m-d')>$config['endDate'])break;
            if($config['endCondition']==='after_occurrences'&&$generated+count($result)>=$config['occurrenceCount'])break;
            if(self::matches($config,$date))$result[]=$date->format('Y-m-d');
        }
        return $result;
    }

    public static function next(array $config,?string $cursor,string $today,int $generated): string
    {
        $after=max($today,$cursor??$today);
        $through=(new \DateTimeImmutable($after))->modify('+100 years')->format('Y-m-d');
        if($config['endCondition']==='after_occurrences'&&$generated>=$config['occurrenceCount'])return '';
        $from=max($config['startDate'],(new \DateTimeImmutable($after))->modify('+1 day')->format('Y-m-d'));
        for($date=new \DateTimeImmutable($from,new \DateTimeZone('UTC'));$date->format('Y-m-d')<=$through;$date=$date->modify('+1 day')) {
            if($config['endCondition']==='on_date'&&$date->format('Y-m-d')>$config['endDate'])return '';
            if(self::matches($config,$date))return $date->format('Y-m-d');
        }
        return '';
    }
}
