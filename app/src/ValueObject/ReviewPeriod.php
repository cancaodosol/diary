<?php

namespace App\ValueObject;

use DateTimeImmutable;

/**
 * 読み返しの単位となる期間。上旬（1〜10日）・中旬（11〜20日）・下旬（21日〜月末）のいずれか。
 */
class ReviewPeriod
{
    private DateTimeImmutable $startDate;

    private function __construct(DateTimeImmutable $startDate)
    {
        $this->startDate = $startDate;
    }

    /** 指定日を含む期間を返す */
    public static function containing(\DateTimeInterface $date): self
    {
        $day = (int)$date->format('j');
        $startDay = $day <= 10 ? 1 : ($day <= 20 ? 11 : 21);
        return new self(new DateTimeImmutable($date->format('Y-m-') . sprintf('%02d', $startDay)));
    }

    public function previous(): self
    {
        return self::containing($this->startDate->modify('-1 day'));
    }

    public function next(): self
    {
        return self::containing($this->getEndDate()->modify('+1 day'));
    }

    public function getStartDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): DateTimeImmutable
    {
        return $this->startDate->format('j') === '21'
            ? $this->startDate->modify('last day of this month')
            : $this->startDate->modify('+9 days');
    }

    public function getLabel(): string
    {
        $names = ['1' => '上旬', '11' => '中旬', '21' => '下旬'];
        return $this->startDate->format('Y年n月') . $names[$this->startDate->format('j')];
    }

    /** @return DateTimeImmutable[] 古い順 */
    public function getDates(): array
    {
        $dates = [];
        for ($date = $this->startDate; $date <= $this->getEndDate(); $date = $date->modify('+1 day')) {
            $dates[] = $date;
        }
        return $dates;
    }
}
