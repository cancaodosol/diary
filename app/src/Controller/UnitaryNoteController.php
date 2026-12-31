<?php

namespace App\Controller;

use App\Entity\NoteTags;
use App\Entity\UnitaryNote;
use App\Entity\Diary;
use App\Entity\HouseholdAccountRecord;
use App\Entity\JournalCategory;
use App\Helpers\DateHelper;
use App\Helpers\HouseholdAccountRecordRowParser;

use DateTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Doctrine\Persistence\ManagerRegistry;

use App\Form\UnitaryNoteType;

class UnitaryNoteController extends BaseController
{
    /**
     * @Route("/unitary/t", name="app_unitary")
     */
    public function index(Request $request, ManagerRegistry $doctrine): Response
    {
        $tags = $this->getTags($doctrine);

        $tagName = $request->query->get("tagName", "All");
        $mode = $request->query->get("mode", "");
        $date = $this->transferDate($request->query->get("date", "today"));
        $months = $request->query->get("months", $mode != "calender" ? "1" : "3");

        $enddate = DateTime::createFromFormat('Y-m-d', $date);
        $startdate = $request->query->get("months") && $mode == "calender" ?
            DateTime::createFromFormat('Y-m-d', $date)->modify("-{$months} months") : 
            DateTime::createFromFormat('Y-m-d', $date)->modify("-7 days");

        if($tagName == 'All')
        {
            if($mode == "calender")
            {
                $dateHelper = new DateHelper();
                $calender_dates = $dateHelper->getDatesInTheLastWeeks($enddate, 4 * ($months + 1));
                $calender_notes = $doctrine->getRepository(UnitaryNote::class)
                    ->findInTerm($calender_dates[0]->getValue(), $calender_dates[count($calender_dates)-1]->getValue());
                return $this->viewNotesByCalenderFormat($tags, null, $calender_notes, $calender_dates, $doctrine);
            }

            $notes = $doctrine->getRepository(UnitaryNote::class)
                ->findInTerm($startdate, $enddate);

            return $this->render('unitary_note/views_units.html.twig', [
                'form_name' => '',
                'tags' => $tags,
                'note_units' => $this->createNoteUnits($notes, $doctrine),
            ]);
        }

        $tag = $doctrine->getRepository(NoteTags::class)
            ->findOneBy(["name" => $tagName]);
        $notesInterator = $tag->getUnitaryNotes()->getIterator();
        $notesInterator->uasort(function($pA , $pB){
                if($pA->getDate() < $pB->getDate()) return 1;
                if($pA->getDate() > $pB->getDate()) return -1;
                if($pA->getTitle() < $pB->getTitle()) return 1;
                if($pA->getTitle() > $pB->getTitle()) return -1;
                return 0;
            });
        $notes = iterator_to_array($notesInterator, false);

        if($mode == "card")
        {
            return $this->render('unitary_note/views_cards.html.twig', [
                'form_name' => '',
                'tags' => $tags,
                'thisTag' => $tag,
                'notes' => $notes,
            ]);
        } elseif($mode == "calender") {
            $dateHelper = new DateHelper();
            $calender_dates = $dateHelper->getDatesInTheLastWeeks(new DateTime(), 16);
            return $this->viewNotesByCalenderFormat($tags, $tag, $notes, $calender_dates, $doctrine);
        } else {
            return $this->render('unitary_note/views.html.twig', [
                'form_name' => '',
                'tags' => $tags,
                'thisTag' => $tag,
                'notes' => $notes,
            ]);
        }
    }
    /**
     * @Route("/unitary/monthly", name="app_unitary_monthly")
     */
    public function index_monthly(Request $request, ManagerRegistry $doctrine): Response
    {
        $tags = $this->getTags($doctrine);

        $tagName = $request->query->get("tagName", "");
        $month = $request->query->get("month", date('Y-m'));

        $thisTag = $tagName != "" ? $doctrine->getRepository(NoteTags::class)->findOneBy(["name" => $tagName]) : null;
        $tagIds = [];
        if($thisTag) {
            $tagIds[] = $thisTag->getId();
            foreach($thisTag->getChildrenTags() ?? [] as $tag){
                $tagIds[] = $tag->getId();
            }
        }

        $startdate = DateTime::createFromFormat('Y-m-d', $month . "-01");
        $enddate = (clone $startdate)->modify('last day of this month');
        $weeks = $this->calcWeeksInMonth($month);

        $dateHelper = new DateHelper();
        $calender_dates = $dateHelper->getDatesInTheLastWeeks($enddate, $weeks);
        $calender_notes = $doctrine->getRepository(UnitaryNote::class)
            ->findInTermWithTagName($calender_dates[0]->getValue(), $calender_dates[count($calender_dates)-1]->getValue(), $tagIds);
        
        $notes = $this->createCalenderNotes($calender_notes, $calender_dates, $doctrine);

        return $this->render('unitary_note/views_calender_monthly.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'thisTag' => $thisTag,
            'calender_notes' => $notes,
            'this_month' => $month,
            'previous_month' => date('Y-m', strtotime($month . '-01 -1 month')),
            'next_month' => date('Y-m', strtotime($month . '-01 +1 month'))
        ]);
        return $this->viewNotesByCalenderFormat($tags, null, $calender_notes, $calender_dates, $doctrine);
    }

    private function calcWeeksInMonth(string $month): int
    {
        $startdate = DateTime::createFromFormat('Y-m-d', $month . "-01");
        $enddate = (clone $startdate)->modify('last day of this month');
        $preMonthDaysInFirstWeek = (int)$startdate->format("w") == 0 ? 6 : (int)$startdate->format("w") - 1;
        return (int)ceil(($enddate->diff($startdate)->days + 1 + $preMonthDaysInFirstWeek) / 7);
    }

    private function viewNotesByCalenderFormat($tags, $tag, $notes, $calender_dates, $doctrine): Response
    {
        $calender_notes = $this->createCalenderNotes($notes, $calender_dates, $doctrine);

        return $this->render('unitary_note/views_calender.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'thisTag' => $tag,
            'notes' => $notes,
            'calender_notes' => $calender_notes,
        ]);
    }

    private function createCalenderNotes($notes, $calender_dates, $doctrine): array
    {
        $calender_notes = [];

        $titles = [];
        if(count($notes) > 0){
            $diaries = $doctrine->getRepository(Diary::class)->findInTerm($notes[0]->getDate(), $notes[count($notes)-1]->getDate());
            foreach($diaries as $diary)
            {
                $titles[$diary->getDateString()] = $diary->getText();
            }
        }

        $note_index = 0;
        for ($i = 0; $i < count($calender_dates); $i++) {
            $calender_date = $calender_dates[$i];
            $calender_date_notes = [];
            for ($j = $note_index; $j < count($notes); $j++) {
                $note = $notes[$j];
                if($calender_date->format('Y-n-j') != $note->getDate()->format('Y-n-j')){
                    if(count($calender_date_notes) == 0) continue;
                    $note_index = $j;
                    break;
                }
                $calender_date_notes[] = $note;
            }
            $calender_notes[] = [
                "month" => $calender_date->format('Y-m'),
                "date" => $calender_date,
                "title" => $titles[$calender_date->getDateString()] ?? "",
                "notes" => $calender_date_notes,
            ];
        }

        return array_reverse($calender_notes);
    }

    /**
     * @Route("/unitary/d/{date}", name="app_unitary_date")
     */
    public function index_diary(ManagerRegistry $doctrine, string $date): Response
    {
        $date = $this->transferDate($date);
        $notes = $doctrine->getRepository(UnitaryNote::class)->findBy(
            ['date' => DateTime::createFromFormat('Y-m-d', $date)],
            ["title" => "ASC"]);
        
        if(count($notes) == 0)
        {
            // 日付と日記タイトルを表示するため、空の記事からユニットを作り、記事一覧だけ空にする
            $note = new UnitaryNote();
            $note->setDate(DateTime::createFromFormat('Y-m-d', $date));
            $noteUnits = $this->createNoteUnits([$note], $doctrine);
            $noteUnits[0]['notes'] = [];
        }
        else
        {
            $noteUnits = $this->createNoteUnits($notes, $doctrine);
        }

        $tags = $this->getTags($doctrine);

        return $this->render('unitary_note/views_units.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'note_units' => $noteUnits,
            'review_date' => $noteUnits[0]['date'],
        ]);
    }

    /**
     * @Route("/unitary/new/{date}", name="new_unitary")
     */
    public function newUnitary(Request $request, ManagerRegistry $doctrine, string $date=''): Response
    {
        $note = new UnitaryNote();
        if($date != '')
        {
            $note->setDate(DateTime::createFromFormat('Y-m-d', $date));
        }

        $form = $this->createForm(UnitaryNoteType::class, $note);
        $form->handleRequest($request);
        if($form->isSubmitted() && $form->isValid())
        {
            $note = $form->getData();
            $title = $note->getStartedAndFinishedAt()."　".$note->getTitle();
            $note->setTitle($title);

            // 更新処理
            $entityManager = $doctrine->getManager();
            $entityManager->persist($note);
            $entityManager->flush();

            return $this->redirectToRoute('new_unitary_with_compact', [
                'date' => $note->getDateString()
            ]);
        }
        
        $tags = $this->getTags($doctrine);

        return $this->renderForm('./new.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/unitary/edit/{id}", name="edit_unitary")
     */
    public function editUnitary(Request $request, ManagerRegistry $doctrine, int $id): Response
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $id]);
        if(!$note)
        {
            $note = new UnitaryNote('');
        }
        $note->setStartedAt(".");
        $note->setFinishedAt(".");

        $form = $this->createForm(UnitaryNoteType::class, $note);
        $form->handleRequest($request);
        if($form->isSubmitted() && $form->isValid())
        {
            $note = $form->getData();
            $entityManager = $doctrine->getManager();
            $entityManager->persist($note);
            $entityManager->flush();
            return $this->redirectToRoute('app_unitary_date', [
                'date' => $note->getDateString()
            ]);
        }

        $tags = $this->getTags($doctrine);

        return $this->renderForm('./new.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/api/unitary/{date}/{mode}", name="api_get_unitary")
     */
    public function apiGetUnitary(Request $request, ManagerRegistry $doctrine, string $mode='3days', string $date=''): JsonResponse
    {
        $note = new UnitaryNote();
        if($date == '') $date = "today";
        $date = $this->transferDate($date);

        $notes = [];
        if($mode == '1day'){
            $notes = $doctrine->getRepository(UnitaryNote::class)->findBy(
                ['date' => DateTime::createFromFormat('Y-m-d', $date)],
                ["title" => "ASC"]);
        } elseif($mode == '2day') {
            $notes = $doctrine->getRepository(UnitaryNote::class)
                ->findInTerm(
                    (DateTime::createFromFormat('Y-m-d', $date))->setTime(0, 0)->modify('-1 days'),
                    (DateTime::createFromFormat('Y-m-d', $date))
                );
        } else {
            $notes = $doctrine->getRepository(UnitaryNote::class)
                ->findInTerm(
                    (DateTime::createFromFormat('Y-m-d', $date))->setTime(0, 0)->modify('-2 days'),
                    (DateTime::createFromFormat('Y-m-d', $date))->setTime(0, 0)->modify('+1 days')
                );
        }

        $units = $this->createNoteUnits($notes, $doctrine);
        
        $results = [];
        foreach ($units as $unit) {
            $newUnit = [
                'date' => $unit['date'],
                'dateWithYoubi' => $unit['dateWithYoubi'],
                'preDate' => $unit['preDate'],
                'nextDate' => $unit['nextDate'],
                'title' => $unit['title'],
                'notes' => []
            ];
            foreach ($unit["notes"] as $note) {
                $newUnit["notes"][] = $note->toArray();
            }
            $results[] = $newUnit;
        }

        return new JsonResponse(["units" => $results]);
    }

    /**
     * 指定日の前（prev）または次（next）の１ヶ月分の記事を、一覧に追加するHTMLで返す。指定日自身は含まない。
     * prev は新しい順、next は古い順に並べる。
     *
     * @Route("/api/unitary_month/{direction}/{date}", name="api_get_unitary_month", methods={"GET"},
     *     requirements={"direction"="prev|next", "date"="\d{4}-\d{1,2}-\d{1,2}"})
     */
    public function apiGetUnitaryMonth(ManagerRegistry $doctrine, string $direction, string $date): JsonResponse
    {
        $isNext = $direction == 'next';
        $baseDate = DateTime::createFromFormat('!Y-m-d', $date);

        $nearDate = (clone $baseDate)->modify($isNext ? '+1 day' : '-1 day');
        $farDate = (clone $baseDate)->modify($isNext ? '+1 month' : '-1 month');
        if($farDate->format('d') != $baseDate->format('d'))
        {
            // 1/31の１ヶ月後が3/3になるような月あふれは、本来の月の末日に揃える
            $farDate->modify('last day of previous month');
        }

        $startdate = $isNext ? $nearDate : $farDate;
        $enddate = $isNext ? $farDate : $nearDate;

        $notes = $doctrine->getRepository(UnitaryNote::class)->findInTerm($startdate, $enddate);
        $units = $this->createNoteUnits($notes, $doctrine);
        if($isNext) $units = array_reverse($units);

        return new JsonResponse([
            'html' => $this->renderView('unitary_note/_note_units_month.html.twig', [
                'note_units' => $units,
                'startdate' => $startdate,
                'enddate' => $enddate,
            ]),
            'nextUrl' => $this->generateUrl('api_get_unitary_month', [
                'direction' => $direction,
                'date' => $farDate->format('Y-m-d'),
            ]),
        ]);
    }

    /**
     * @Route("/api/unitary_tag/{tagName}", name="api_get_unitary_by_tag")
     */
    public function apiGetUnitaryByTag(Request $request, ManagerRegistry $doctrine, string $tagName): JsonResponse
    {
        $tag = $doctrine->getRepository(NoteTags::class)
            ->findOneBy(["name" => $tagName]);
        $notes = $doctrine->getRepository(UnitaryNote::class)->findInNumberWithTagName([$tag->getId()]);

        $units = $this->createNoteUnits($notes, $doctrine);
        
        $results = [];
        foreach ($units as $unit) {
            $newUnit = [
                'date' => $unit['date'],
                'dateWithYoubi' => $unit['dateWithYoubi'],
                'preDate' => $unit['preDate'],
                'nextDate' => $unit['nextDate'],
                'title' => $unit['title'],
                'notes' => []
            ];
            foreach ($unit["notes"] as $note) {
                $newUnit["notes"][] = $note->toArray();
            }
            $results[] = $newUnit;
        }

        return new JsonResponse(["units" => $results]);
    }

    /**
     * @Route("/api/unitary_one/{noteId}", name="api_get_one_unitary", methods={"GET"})
     */
    public function apiGetOneUnitary(Request $request, ManagerRegistry $doctrine, string $noteId): JsonResponse
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $noteId ]);

        if(!$note){
            throw $this->createNotFoundException('The note with ID ' . $noteId . ' was not found.');
        }

        return new JsonResponse([
            "noteId" => $noteId,
            "note" => $note->toArray()
        ]);
    }

    /**
     * @Route("/api/unitary_edit/{noteId}", name="api_edit_unitary", methods={"POST"})
     */
    public function apiEditUnitary(Request $request, ManagerRegistry $doctrine, string $noteId): JsonResponse
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $noteId ]);
        if(!$note){
            throw $this->createNotFoundException('The note with ID ' . $noteId . ' was not found.');
        }

        $postData = json_decode($request->getContent(), true);
        $note->setText($postData["text"]);

        $entityManager = $doctrine->getManager();
        $entityManager->persist($note);
        $entityManager->flush();

        return new JsonResponse([
            "noteId" => $noteId,
            "note" => $note->toArray()
        ]);
    }

    /**
     * @Route("/unitary/new_w/{date}", name="new_unitary_with_compact")
     */
    public function newUnitaryWithCompact(Request $request, ManagerRegistry $doctrine, string $date=''): Response
    {
        $note = new UnitaryNote();

        if($date != ''){
            $note->setDate(DateTime::createFromFormat('Y-m-d', $this->transferDate($date)));
        }
        $datestr = $note->getDate()->format('Y-m-d');

        $tagName = $request->get("tagName");
        if($tagName != ""){
            $tag = $doctrine->getRepository(NoteTags::class)->findOneBy(["name" => $tagName]);
            $note->addTag($tag);
        }

        $form = $this->createForm(UnitaryNoteType::class, $note);
        $form->handleRequest($request);

        $householdAccountRecords = [];
        if($form->isSubmitted())
        {
            $householdAccountRecords = $this->buildHouseholdAccountRecordsFromRequest($request, $note, $doctrine, $form);
        }

        if($form->isSubmitted() && $form->isValid())
        {
            $note = $form->getData();
            $title = $note->getStartedAndFinishedAt()."　".$note->getTitle();
            $note->setTitle($title);
            $tagName = count($note->getTags()) ? $note->getTags()[0]->getName() : "";

            foreach ($householdAccountRecords as $record) {
                $note->addHouseholdAccountRecord($record);
            }

            // 更新処理
            $entityManager = $doctrine->getManager();
            $entityManager->persist($note);
            $entityManager->flush();

            return $this->redirectToRoute('new_unitary_with_compact', [
                'date' => $note->getDateString(),
                'tagName' => $tagName,
            ]);
        }

        $notes = $doctrine->getRepository(UnitaryNote::class)
            ->findInTerm(
                (DateTime::createFromFormat('Y-m-d', $datestr))->setTime(0, 0)->modify('-2 days'),
                (DateTime::createFromFormat('Y-m-d', $datestr))->setTime(0, 0)->modify('+1 days')
            );

        $tags = $this->getTags($doctrine);

        return $this->renderForm('./unitary_note/withnew.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'form' => $form,
            'note_units' => $this->createNoteUnits($notes, $doctrine),
            'journal_categories' => $this->getJournalCategories($doctrine),
            'household_rows' => $this->buildHouseholdRowsViewData($request, $note),
            'household_account_record_types' => HouseholdAccountRecord::TYPES,
            'household_account_record_default_type' => HouseholdAccountRecord::TYPE_EXPENSE,
        ]);
    }

    /**
     * @Route("/unitary/edit_w/{id}", name="edit_unitary_with_compact")
     */
    public function editUnitaryWithCompact(Request $request, ManagerRegistry $doctrine, int $id): Response
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $id]);
        if(!$note)
        {
            $note = new UnitaryNote('');
        }
        $note->setStartedAt(".");
        $note->setFinishedAt(".");

        $form = $this->createForm(UnitaryNoteType::class, $note);
        $form->handleRequest($request);

        $householdAccountRecords = [];
        if($form->isSubmitted())
        {
            $householdAccountRecords = $this->buildHouseholdAccountRecordsFromRequest($request, $note, $doctrine, $form);
        }

        if($form->isSubmitted() && $form->isValid())
        {
            $note = $form->getData();

            foreach ($householdAccountRecords as $record) {
                $note->addHouseholdAccountRecord($record);
            }

            $entityManager = $doctrine->getManager();
            $entityManager->persist($note);
            $entityManager->flush();
            return $this->redirectToRoute('new_unitary_with_compact', [
                'date' => $note->getDateString()
            ]);
        }

        $notes = $doctrine->getRepository(UnitaryNote::class)
            ->findInTerm(
                (clone $note->getDate())->setTime(0, 0)->modify('-2 days'),
                (clone $note->getDate())->setTime(0, 0)->modify('+1 days')
            );

        $tags = $this->getTags($doctrine);

        return $this->renderForm('./unitary_note/withnew.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'form' => $form,
            'note_units' => $this->createNoteUnits($notes, $doctrine),
            'journal_categories' => $this->getJournalCategories($doctrine),
            'household_rows' => $this->buildHouseholdRowsViewData($request, $note),
            'household_account_record_types' => HouseholdAccountRecord::TYPES,
            'household_account_record_default_type' => HouseholdAccountRecord::TYPE_EXPENSE,
        ]);
    }

    /**
     * @Route("/unitary/view/{id}", name="view_unitary")
     */
    public function viewUnitary(Request $request, ManagerRegistry $doctrine, int $id): Response
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $id]);
        if(!$note)
        {
            $note = new UnitaryNote('');
        }

        $tags = $this->getTags($doctrine);

        return $this->renderForm('unitary_note/view.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'note' => $note,
        ]);
    }

    /**
     * @Route("/unitary/view_raw/{id}", name="view_raw_unitary")
     */
    public function viewRawUnitary(Request $request, ManagerRegistry $doctrine, int $id): Response
    {
        $note = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['id' => $id]);
        if(!$note)
        {
            $note = new UnitaryNote('');
        }

        $tags = $this->getTags($doctrine);

        return $this->renderForm('unitary_note/view_raw.html.twig', [
            'form_name' => '',
            'tags' => $tags,
            'note' => $note,
        ]);
    }

    /**
     * @Route("/unitary/transfer", name="transfer_unitary")
     */
    public function transferUnitary(Request $request, ManagerRegistry $doctrine): Response
    {
        $diaries = $doctrine->getRepository(Diary::class)
            ->findBy([], ["date" => "DESC"]);
        
        foreach($diaries as $diary){
            $notes = [];
            $units = explode('<hr>', $diary->getText());
            foreach($units as $unit)
            {
                $pattern = '@<strong>(.*)</strong>@';
                $title = '';
                $text = '';
                if( preg_match_all($pattern, $unit, $result) ){
                    $title_html = $result[0][0];
                    $title = $result[1][0];
                    $nowHour = (int)substr($title, 0, 2);
                    $text = str_replace($title_html, '', $unit);
                }
                $text = trim($text);
                $note = New UnitaryNote();
                $note->setDate($diary->getDate());
                $note->setTitle($title);
                $note->setText($text);
                $notes[] = $note;
            }

            $preHour = 0;
            $plus24hours = false;
            foreach($notes as $note){
                $title = $note->getTitle();

                // すでに同じタイトルのものがあった場合は、
                $dbNote = $doctrine->getRepository(UnitaryNote::class)->findOneBy(['title' => $title, 'date' => $note->getDate()]);
                if($dbNote) continue;

                $nowHour = (int)substr($title, 0, 2);
                if($plus24hours == false && $nowHour < $preHour) $plus24hours = true;
                if($plus24hours == true){
                    $title = str_replace(substr($title, 0, 3), sprintf("%'.02d:", $nowHour + 24), $title);
                }
                if($title != $note->getTitle()) $note->setTitle($title);
                $entityManager = $doctrine->getManager();
                $entityManager->persist($note);
                $entityManager->flush();
                $preHour = $nowHour;
            }
        }

        return $this->redirectToRoute('app_unitary');
    }

    /** 
     * 特定の日付文字列が来た場合は、変換して返す。today, yesterday
     */
    private function transferDate(string $date): string
    {
        switch ($date) {
            case 'today':
                return date('Y-m-d');
                break;
            case 'yesterday':
                return date('Y-m-d', strtotime("-1 days"));
                break;
            case '-1week':
                return date('Y-m-d', strtotime("-7 days"));
                break;
            case '-10days':
                return date('Y-m-d', strtotime("-10 days"));
                break;
            case '-2weeks':
                return date('Y-m-d', strtotime("-14 days"));
                break;
            case '-1month':
                return date('Y-m-d', strtotime("-1 months"));
                break;
            case '-2months':
                return date('Y-m-d', strtotime("-2 months"));
                break;
            case '-3months':
                return date('Y-m-d', strtotime("-3 months"));
                break;
            case '-100days':
                return date('Y-m-d', strtotime("-100 days"));
                break;
            default:
                return $date;
                break;
            }
    }

    private function getJournalCategories(ManagerRegistry $doctrine): array
    {
        return $doctrine->getRepository(JournalCategory::class)->findBy([], ['name' => 'ASC']);
    }

    /**
     * リクエストの household_records[itemName|amount|journalCategoryId|type][] を取り出す。
     *
     * @return array{0: string[], 1: string[], 2: string[], 3: string[]}
     */
    private function extractHouseholdRecordRequestArrays(Request $request): array
    {
        $requestRows = $request->request->all('household_records');

        return [
            $requestRows['id'] ?? [],
            $requestRows['itemName'] ?? [],
            $requestRows['amount'] ?? [],
            $requestRows['journalCategoryId'] ?? [],
            $requestRows['type'] ?? [],
        ];
    }

    /**
     * 家計簿入力欄のリクエスト値を検証し、保存可能な HouseholdAccountRecord の配列を返す。
     * 検証エラーがあれば $form にエラーとして追加し、対象行は結果から除外する。
     *
     * @return HouseholdAccountRecord[]
     */
    private function buildHouseholdAccountRecordsFromRequest(
        Request $request,
        UnitaryNote $note,
        ManagerRegistry $doctrine,
        FormInterface $form
    ): array {
        [$ids, $itemNames, $amounts, $journalCategoryIds, $types] = $this->extractHouseholdRecordRequestArrays($request);

        $parser = new HouseholdAccountRecordRowParser();
        $result = $parser->parse($ids, $itemNames, $amounts, $journalCategoryIds, $types);

        $records = [];
        foreach ($result['rows'] as $row) {
            $category = $doctrine->getRepository(JournalCategory::class)->find($row->getJournalCategoryId());
            if (!$category) {
                $result['errors'][] = '指定された仕訳分類が見つかりません。';
                continue;
            }

            $record = $row->getId() !== null ? $doctrine->getRepository(HouseholdAccountRecord::class)->find($row->getId()) :new HouseholdAccountRecord(); 
            $record->setItemName($row->getItemName());
            $record->setAmount($row->getAmount());
            $record->setJournalCategory($category);
            $record->setDate($note->getDate());
            $record->setType($row->getType());
            $records[] = $record;
        }

        foreach ($result['errors'] as $error) {
            $form->addError(new FormError($error));
        }

        return $records;
    }

    /**
     * 家計簿入力欄の画面表示用データを組み立てる。
     * POST 済みなら入力途中の値を保持し、GET（初期表示・編集画面表示）なら
     * 既存レコードを表示し、レコードが無ければ空の1行を表示する。
     *
     * @return array<int, array{itemName: string, amount: string, journalCategoryId: string, type: string}>
     */
    private function buildHouseholdRowsViewData(Request $request, UnitaryNote $note): array
    {
        if ($request->isMethod('POST')) {
            [$itemNames, $amounts, $journalCategoryIds, $types] = $this->extractHouseholdRecordRequestArrays($request);
            $rowCount = max(count($itemNames), count($amounts), count($journalCategoryIds), 1);

            $rows = [];
            for ($i = 0; $i < $rowCount; $i++) {
                $rows[] = [
                    'id' => $ids[$i] ?? '',
                    'itemName' => $itemNames[$i] ?? '',
                    'amount' => $amounts[$i] ?? '',
                    'journalCategoryId' => $journalCategoryIds[$i] ?? '',
                    'type' => $types[$i] ?? '',
                ];
            }

            return $rows;
        }

        $rows = [];
        foreach ($note->getHouseholdAccountRecords() as $record) {
            $rows[] = [
                'id' => $record->getId(),
                'itemName' => $record->getItemName(),
                'amount' => (string) $record->getAmount(),
                'journalCategoryId' => (string) $record->getJournalCategory()->getId(),
                'type' => $record->getType(),
            ];
        }

        if ($rows === []) {
            $rows[] = ['id' => '', 'itemName' => '', 'amount' => '', 'journalCategoryId' => '', 'type' => HouseholdAccountRecord::TYPE_EXPENSE];
        }

        return $rows;
    }

    private function createNoteUnits($notes, ManagerRegistry $doctrine)
    {
        $noteUnits = [];
        if(count($notes) == 0) return $noteUnits;

        $titles = [];
        $diaries = $doctrine->getRepository(Diary::class)->findInTerm($notes[0]->getDate(), $notes[count($notes)-1]->getDate());
        foreach($diaries as $diary)
        {
            $titles[$diary->getDateString()] = $diary->getText();
        }

        $preDate = $notes[0]->getDateString();
        $unit = [
            'date' => $preDate,
            'dateWithYoubi' => $notes[0]->getDateStringWithYoubi(),
            'preDate' => $notes[0]->getPreDateString(),
            'nextDate' => $notes[0]->getNextDateString(),
            'title' => $titles[$preDate] ?? '',
            'notes' => []
        ];
        foreach($notes as $note)
        {
            if($preDate == $note->getDateString())
            {
                $unit['notes'][] = $note;
            }
            else
            {
                $noteUnits[] = $unit;

                $nowDate = $note->getDateString();
                $newUnit = [];
                $newUnit = [
                    'date' => $nowDate,
                    'dateWithYoubi' => $note->getDateStringWithYoubi(),
                    'preDate' => $note->getPreDateString(),
                    'nextDate' => $note->getNextDateString(),
                    'title' => $titles[$nowDate] ?? '',
                    'notes' => []
                ];

                $unit = $newUnit;
                $preDate = $nowDate;
                $unit['notes'][] = $note;
            }
        }
        $noteUnits[] = $unit;
        return $noteUnits;
    }
}
