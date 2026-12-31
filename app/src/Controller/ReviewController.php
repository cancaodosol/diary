<?php

namespace App\Controller;

use App\Entity\Diary;
use App\Entity\UnitaryNote;
use App\Helpers\DateHelper;
use App\ValueObject\JapaneseDate;
use App\ValueObject\NoteTime;
use App\ValueObject\ReviewPeriod;
use DateTime;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * 日記の読み返し。約10日ごとに、俯瞰図と行動ログを交互に表示する。
 */
class ReviewController extends BaseController
{
    /** 追加読み込み１回あたりの期間数（３期間で約30日） */
    private const PERIODS_PER_LOAD = 3;

    /** 俯瞰図の時間軸。記録がこの範囲を超える場合だけ広げる */
    private const AXIS_START_HOUR = 7;
    private const AXIS_END_HOUR = 24;
    private const AXIS_MAX_HOUR = 36;

    /**
     * @Route("/unitary/review/{date}", name="app_unitary_review", methods={"GET"},
     *     requirements={"date"="\d{4}-\d{1,2}-\d{1,2}"})
     */
    public function index(Request $request, ManagerRegistry $doctrine, string $date = ''): Response
    {
        // 日付欄からは ?date= で届くため、日付入りのURLに揃える
        $inputDate = $request->query->get('date', '');
        if($inputDate != '')
        {
            return $this->redirectToRoute('app_unitary_review', [
                'date' => $this->parseDate($inputDate)->format('Y-m-d'),
            ]);
        }

        $selectedDate = $this->parseDate($date);
        $period = ReviewPeriod::containing($selectedDate);

        return $this->render('unitary_note/views_review.html.twig', [
            'form_name' => '',
            'tags' => $this->getTags($doctrine),
            'periods' => [$this->createPeriodView($period, $doctrine)],
            'start_date' => $selectedDate->format('Y-m-d'),
            'selected_date' => $date == '' ? '' : $selectedDate->format('Y-m-d'),
            'shortcuts' => $this->createShortcuts(),
            'prev_url' => $this->createLoadUrl('prev', $period->previous()),
            'next_url' => $this->createLoadUrl('next', $period->next()),
        ]);
    }

    /**
     * 指定日を含む期間から、prev は過去へ、next は未来へ３期間分を、画面に追加するHTMLで返す。
     *
     * @Route("/api/unitary_review/{direction}/{date}", name="api_get_unitary_review", methods={"GET"},
     *     requirements={"direction"="prev|next", "date"="\d{4}-\d{1,2}-\d{1,2}"})
     */
    public function apiGetReview(ManagerRegistry $doctrine, string $direction, string $date): JsonResponse
    {
        $period = ReviewPeriod::containing($this->parseDate($date));
        $periods = [];
        for ($i = 0; $i < self::PERIODS_PER_LOAD; $i++) {
            $periods[] = $this->createPeriodView($period, $doctrine);
            $period = $direction == 'next' ? $period->next() : $period->previous();
        }

        return new JsonResponse([
            'html' => $this->renderView('unitary_note/_review_periods.html.twig', ['periods' => $periods]),
            'nextUrl' => $this->createLoadUrl($direction, $period),
        ]);
    }

    private function parseDate(string $date): DateTime
    {
        if($date == '') return new DateTime('today');

        if(!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))
        {
            throw $this->createNotFoundException('日付が正しくありません。');
        }
        return (new DateTime('today'))->setDate((int)$m[1], (int)$m[2], (int)$m[3]);
    }

    /** @return array<string, string> 表示名 => 日付 */
    private function createShortcuts(): array
    {
        $today = new DateTime('today');
        $dateHelper = new DateHelper();
        return [
            '10日前' => (clone $today)->modify('-10 days')->format('Y-m-d'),
            '1ヶ月前' => $dateHelper->getMonthsAgo($today, 1)->format('Y-m-d'),
            '半年前' => $dateHelper->getMonthsAgo($today, 6)->format('Y-m-d'),
            '1年前' => $dateHelper->getMonthsAgo($today, 12)->format('Y-m-d'),
        ];
    }

    private function createLoadUrl(string $direction, ReviewPeriod $period): string
    {
        return $this->generateUrl('api_get_unitary_review', [
            'direction' => $direction,
            'date' => $period->getStartDate()->format('Y-m-d'),
        ]);
    }

    private function createPeriodView(ReviewPeriod $period, ManagerRegistry $doctrine): array
    {
        $notes = $doctrine->getRepository(UnitaryNote::class)
            ->findInTerm($period->getStartDate(), $period->getEndDate());
        $diaries = $doctrine->getRepository(Diary::class)
            ->findInTerm($period->getStartDate(), $period->getEndDate());

        $diaryTexts = [];
        foreach ($diaries as $diary) {
            $diaryTexts[$diary->getDateString()] = $diary->getText();
        }

        $entriesByDate = [];
        $legend = [];
        $axisStart = self::AXIS_START_HOUR * 60;
        $axisEnd = self::AXIS_END_HOUR * 60;
        foreach ($notes as $note) {
            $time = new NoteTime($note->getTitle());
            $mainTag = $note->getTags()->first() ?: null;
            if($mainTag) $legend[$mainTag->getId()] = $mainTag;
            if($time->getStart() !== null)
            {
                $axisStart = min($axisStart, $time->getStart());
                $axisEnd = max($axisEnd, $time->getEnd() ?? $time->getStart());
            }
            $entriesByDate[$note->getDateString()][] = ['note' => $note, 'time' => $time, 'main_tag' => $mainTag];
        }

        $days = [];
        foreach ($period->getDates() as $date) {
            $key = $date->format('Y-n-j');
            $entries = $entriesByDate[$key] ?? [];
            $days[] = [
                'date' => $date,
                'youbi' => (new JapaneseDate(DateTime::createFromImmutable($date)))->getYoubi(),
                'diary_text' => $diaryTexts[$key] ?? '',
                'entries' => $entries,
                'wake_up' => $this->findWakeUpTime($entries),
            ];
        }

        return [
            'period' => $period,
            'days' => $days,
            'is_empty' => count($notes) == 0 && count($diaries) == 0,
            'legend' => $legend,
            'axis_start_hour' => intdiv($axisStart, 60),
            'axis_end_hour' => min(self::AXIS_MAX_HOUR, (int)ceil($axisEnd / 60)),
        ];
    }

    private function findWakeUpTime(array $entries): string
    {
        foreach ($entries as $entry) {
            if(mb_strpos($entry['time']->getText(), '起床') !== false) return $entry['time']->getTimeLabel();
        }
        return '';
    }
}
