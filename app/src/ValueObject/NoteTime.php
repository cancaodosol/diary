<?php

namespace App\ValueObject;

/**
 * 記事タイトル「07:30 - 08:10　コーヒー」を、時刻と内容に分けたもの。
 * 深夜は 25:10 のように24時を超えて表記されるため、時刻は0時からの経過分で持つ。
 */
class NoteTime
{
    private const MINUTES_IN_DAY = 1440;

    private ?int $start = null;
    private ?int $end = null;
    private string $timeLabel = '';
    private string $text;

    public function __construct(string $title)
    {
        $this->text = trim($title);

        if(preg_match('/^\s*(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})(?!\d)\s*(.*)$/us', $title, $m))
        {
            $this->start = (int)$m[1] * 60 + (int)$m[2];
            $this->end = $this->normalizeEnd((int)$m[3] * 60 + (int)$m[4]);
            $this->timeLabel = $m[1] . ':' . $m[2];
            $this->text = $m[5];
        }
        elseif(preg_match('/^\s*(\d{1,2}):(\d{2})\s+(?!-)(.*)$/us', $title, $m))
        {
            $this->start = (int)$m[1] * 60 + (int)$m[2];
            $this->timeLabel = $m[1] . ':' . $m[2];
            $this->text = $m[3];
        }
        elseif(preg_match('/^\s*(\d{1,2}):(\d{2})/u', $title, $m))
        {
            // 「08:30ごろ　起床」など。位置だけ読み取り、文言は書かれたまま残す
            $this->start = (int)$m[1] * 60 + (int)$m[2];
        }
    }

    /** 「23:30 - 00:20」のような日またぎは翌日の時刻とみなす。半日を超えるものは書き間違いとして扱わない */
    private function normalizeEnd(int $end): ?int
    {
        if($end >= $this->start) return $end;
        $nextDayEnd = $end + self::MINUTES_IN_DAY;
        return $nextDayEnd - $this->start <= self::MINUTES_IN_DAY / 2 ? $nextDayEnd : null;
    }

    public function getStart(): ?int
    {
        return $this->start;
    }

    public function getEnd(): ?int
    {
        return $this->end;
    }

    public function getTimeLabel(): string
    {
        return $this->timeLabel;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getDurationLabel(): string
    {
        if($this->end === null || $this->end === $this->start) return '';
        $minutes = $this->end - $this->start;
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        return ($hours > 0 ? $hours . '時間' : '') . ($rest > 0 ? $rest . '分' : '');
    }
}
