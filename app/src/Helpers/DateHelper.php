<?php

namespace App\Helpers;

use App\ValueObject\JapaneseDate;

class DateHelper
{
    protected string $weekend_yobi;

    public function __construct(){
        $this->weekend_yobi = "日";
    }

    public function getWeekedndDate(\DateTimeInterface $date)
    {
        $weekend = $date;
        for($i = 0; $i <= 7; $i++){
            if($i != 0) $weekend->modify("+1 day");
            $jDate = new JapaneseDate($weekend);
            if($jDate->getYoubi() == $this->weekend_yobi) break;
        }
        return $weekend;
    }

    public function getDatesInTheLastWeeks(\DateTimeInterface $date, int $weeks) : array
    {
        $dates = $weeks * 7;
        $result = [];
        $weekend = $this->getWeekedndDate($date);
        for($i = 0; $i < $dates; $i++){
            if($i != 0) $date->modify("-1 day");
            $result[] = new JapaneseDate(clone $date);
        }
        return $result;
    }

    /** 指定した月数だけ前の日付を返す。同じ日がない月では、その月の末日にする（8/31の半年前は2/28） */
    public function getMonthsAgo(\DateTimeInterface $date, int $months): \DateTimeImmutable
    {
        $firstDay = new \DateTimeImmutable($date->format('Y-m-01') . " -{$months} months");
        $day = min((int)$date->format('j'), (int)$firstDay->format('t'));
        return $firstDay->setDate((int)$firstDay->format('Y'), (int)$firstDay->format('n'), $day);
    }

    public function getDatesInTheWeek(\DateTimeInterface $date) : array
    {
        return $this->getDatesInTheWeek($date, 1);
    }
}