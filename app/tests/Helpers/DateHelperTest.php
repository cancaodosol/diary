<?php

namespace App\Tests\Helpers;

use DateTime;
use PHPUnit\Framework\TestCase;

use App\Helpers\DateHelper;

class DateHelperTest extends TestCase
{

    public function testGetWeekedndDate(): void
    {
        $helper = new DateHelper();
        $today = new DateTime();
        $d1 = $helper->getWeekedndDate($today);
        print_r($today);
        print_r($d1);
    }

    public function testGetDatesInTheLastWeeks(): void
    {
        $helper = new DateHelper();
        $today = new DateTime();
        $d1 = $helper->getDatesInTheLastWeeks($today, 4);
        print_r($today);
        print_r($d1);
    }

    /** @dataProvider monthsAgoProvider */
    public function testGetMonthsAgo(string $date, int $months, string $expected): void
    {
        $result = (new DateHelper())->getMonthsAgo(new DateTime($date), $months);

        $this->assertSame($expected, $result->format('Y-m-d'));
    }

    public function monthsAgoProvider(): array
    {
        return [
            '同じ日がある月' => ['2026-12-15', 1, '2026-11-15'],
            '同じ日がない月は末日' => ['2026-12-31', 6, '2026-06-30'],
            '年またぎ' => ['2026-01-31', 2, '2025-11-30'],
            'うるう日の1年前' => ['2028-02-29', 12, '2027-02-28'],
        ];
    }
}
