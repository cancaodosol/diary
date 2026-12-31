<?php

namespace App\Tests\ValueObject;

use App\ValueObject\ReviewPeriod;
use DateTime;
use PHPUnit\Framework\TestCase;

class ReviewPeriodTest extends TestCase
{
    /** @dataProvider periodProvider */
    public function testContaining(string $date, string $start, string $end, string $label): void
    {
        $period = ReviewPeriod::containing(new DateTime($date));

        $this->assertSame($start, $period->getStartDate()->format('Y-m-d'));
        $this->assertSame($end, $period->getEndDate()->format('Y-m-d'));
        $this->assertSame($label, $period->getLabel());
    }

    public function periodProvider(): array
    {
        return [
            '上旬の末日' => ['2026-03-10', '2026-03-01', '2026-03-10', '2026年3月上旬'],
            '中旬の初日' => ['2026-03-11', '2026-03-11', '2026-03-20', '2026年3月中旬'],
            '31日まである月の下旬' => ['2026-12-31', '2026-12-21', '2026-12-31', '2026年12月下旬'],
            '2月の下旬' => ['2026-02-21', '2026-02-21', '2026-02-28', '2026年2月下旬'],
        ];
    }

    public function testPreviousAndNextAreContiguousForAYear(): void
    {
        $period = ReviewPeriod::containing(new DateTime('2027-12-25'));
        for ($i = 0; $i < 72; $i++) {
            $previous = $period->previous();
            $this->assertEquals($period->getStartDate(), $previous->getEndDate()->modify('+1 day'));
            $this->assertEquals($period, $previous->next());
            $period = $previous;
        }
    }

    public function testGetDates(): void
    {
        $dates = ReviewPeriod::containing(new DateTime('2026-02-25'))->getDates();

        $this->assertCount(8, $dates);
        $this->assertSame('2026-02-28', $dates[7]->format('Y-m-d'));
    }
}
