<?php

namespace App\Tests\ValueObject;

use App\ValueObject\NoteTime;
use PHPUnit\Framework\TestCase;

class NoteTimeTest extends TestCase
{
    /** @dataProvider titleProvider */
    public function testParse(string $title, ?int $start, ?int $end, string $time, string $duration, string $text): void
    {
        $noteTime = new NoteTime($title);

        $this->assertSame($start, $noteTime->getStart());
        $this->assertSame($end, $noteTime->getEnd());
        $this->assertSame($time, $noteTime->getTimeLabel());
        $this->assertSame($duration, $noteTime->getDurationLabel());
        $this->assertSame($text, $noteTime->getText());
    }

    public function titleProvider(): array
    {
        return [
            '通常' => ['07:30 - 08:10　コーヒー', 450, 490, '07:30', '40分', 'コーヒー'],
            '開始と終了が同じ' => ['07:15 - 07:15　起床', 435, 435, '07:15', '', '起床'],
            '24時を超える表記' => ['23:30 - 25:40　作業', 1410, 1540, '23:30', '2時間10分', '作業'],
            '日またぎ' => ['23:30 - 00:30　作業', 1410, 1470, '23:30', '1時間', '作業'],
            '終了の書き間違い' => ['15:00 - 14:00　作業', 900, null, '15:00', '', '作業'],
            '空白の揺れ' => ['28:28 -  28:50　日記', 1708, 1730, '28:28', '22分', '日記'],
            '開始のみ' => ['09:45　起床', 585, null, '09:45', '', '起床'],
            'およその時刻' => ['08:30ごろ　起床', 510, null, '', '', '08:30ごろ　起床'],
            '終了の形式違い' => ['14:15 - 1500　会議', 855, null, '', '', '14:15 - 1500　会議'],
            '時刻なし' => ['買い物メモ', null, null, '', '', '買い物メモ'],
            '題名なし' => ['10:00 - 10:30　', 600, 630, '10:00', '30分', ''],
        ];
    }
}
