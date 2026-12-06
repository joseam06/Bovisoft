<?php
namespace App\Services;
use App\Models\PushPreference;
use Carbon\CarbonImmutable as Time;
final class PushSchedule {
    public static function quiet(string $time,?string $start,?string $end):bool{return $start&&$end&&($start<$end?$time>=$start&&$time<$end:$time>=$start||$time<$end);}
    public static function nextAllowed(Time $due,PushPreference $p,bool $respectPreferred=true):Time{
        $local=$due->setTimezone($p->timezone);
        if($respectPreferred&&$p->preferred_time&&$local->format('H:i')!==$p->preferred_time){$next=$local->setTimeFromTimeString($p->preferred_time);$local=$next->lt($local)?$next->addDay():$next;}
        if(self::quiet($local->format('H:i'),$p->quiet_start,$p->quiet_end)){$next=$local->setTimeFromTimeString($p->quiet_end);$local=$next->lte($local)?$next->addDay():$next;}
        return $local->utc();
    }
}
