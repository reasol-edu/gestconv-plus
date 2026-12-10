<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\CurrentCentre;
use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PrintableCalendar;
use App\Entity\PrintableCalendarOrientation;
use App\Entity\PrintableCalendarPeriodMode;
use App\Entity\Teacher;
use App\Repository\AcademicYearRepository;
use App\Repository\PrintableCalendarRepository;
use App\Service\PdfRenderer;
use App\Service\PrintableCalendarDateForm;
use App\Service\PrintableCalendarInput;
use App\Service\PrintableCalendarPdfBuilder;
use App\Service\PrintableCalendarPeriodForm;
use App\Service\PrintableCalendarSequenceForm;
use App\Service\TenantContext;
use App\Service\UploadLimits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Utilidades › Generador de calendarios: PDF calendars a teacher builds for themselves — periods, highlighted dates and
 * sequences over a two-months-per-row grid (PrintableCalendarPdfBuilder). Entirely personal:
 * PrintableCalendarRepository::findByOwnerAndId only ever resolves the current teacher's own calendars, so there's no
 * separate voter to check.
 *
 * The controller handles the requests and the calendar's own fields; the dates, periods and sequences (form rows, JSON
 * export/import, create and reconcile) are in PrintableCalendarDateForm, PrintableCalendarPeriodForm and
 * PrintableCalendarSequenceForm.
 *
 * @phpstan-import-type SequenceRow from PrintableCalendarSequenceForm
 * @phpstan-import-type ParsedSequence from PrintableCalendarSequenceForm
 * @phpstan-import-type DateRow from PrintableCalendarDateForm
 * @phpstan-import-type ParsedDate from PrintableCalendarDateForm
 * @phpstan-import-type PeriodRow from PrintableCalendarPeriodForm
 * @phpstan-import-type ParsedPeriod from PrintableCalendarPeriodForm
 * @phpstan-type Values array{title: string, description: string, academicYear: string, startDate: string, endDate: string, nonWorkingDayColor: string, weekendColor: string, orientation: string, fontSizeScale: string, showHeader: string, showFooter: string}
 * @phpstan-type CalendarData array{title: string, description: ?string, startDate: ?\DateTimeImmutable, endDate: ?\DateTimeImmutable, nonWorkingDayColor: ?string, weekendColor: ?string, orientation: PrintableCalendarOrientation, fontSizeScale: int, showHeader: bool, showFooter: bool, dates: list<ParsedDate>, sequences: list<ParsedSequence>, periods: list<ParsedPeriod>}
 * @phpstan-type FormData array{title: string, description: ?string, academicYear: string, startDate: ?\DateTimeImmutable, endDate: ?\DateTimeImmutable, nonWorkingDayColor: ?string, weekendColor: ?string, orientation: PrintableCalendarOrientation, fontSizeScale: int, showHeader: bool, showFooter: bool, dates: list<ParsedDate>, sequences: list<ParsedSequence>, periods: list<ParsedPeriod>}
 */
#[Route('/utilidades/generador-calendarios')]
class CalendarGeneratorController extends AbstractController
{
    use TranslatorTrait;

    public function __construct(
        private readonly PrintableCalendarRepository $calendars,
        private readonly AcademicYearRepository $academicYears,
        private readonly TenantContext $tenantContext,
        private readonly PrintableCalendarPdfBuilder $pdfBuilder,
        private readonly PrintableCalendarSequenceForm $sequences,
        private readonly PrintableCalendarDateForm $dates,
        private readonly PrintableCalendarPeriodForm $periods,
        private readonly PdfRenderer $pdf,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly UploadLimits $uploadLimits,
    ) {}

    #[Route('', name: 'app_utilities_calendar_generator_index')]
    public function index(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $yearId = $request->query->getString('curso');
        $year   = $yearId !== '' ? $this->academicYears->findByCentreAndId($centre, $yearId) : null;
        $year ??= $this->tenantContext->getViewYear($centre) ?? $centre->getActiveAcademicYear();

        $calendars = $year === null ? [] : $this->calendars->findByOwnerAndYear($this->teacher(), $year);

        return $this->render('utilities/calendar_generator/index.html.twig', [
            'centre'        => $centre,
            'year'          => $year,
            'academicYears' => $this->academicYears->findByCentreOrderedByName($centre),
            'calendars'     => $calendars,
        ]);
    }

    #[Route('/nuevo', name: 'app_utilities_calendar_generator_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $values = $this->blankValues();
        $values['academicYear'] = $request->query->getString('curso') ?: ($this->tenantContext->getViewYear($centre) ?? $centre->getActiveAcademicYear())?->getId()->toRfc4122() ?? '';
        [$dateRows, $periodRows, $sequenceRows] = [[], [], []];
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->checkToken($request, 'utilities_calendar');
            [$values, $dateRows, $periodRows, $sequenceRows, $errors, $data] = $this->readForm($request, $centre);
            if ($data !== null) {
                $year     = $this->academicYears->findByCentreAndId($centre, $data['academicYear']) ?? throw $this->createNotFoundException();
                $calendar = $this->create($centre, $year, $data);
                $this->addFlash('success', $this->t('flash.created'));

                return $this->redirectToRoute('app_utilities_calendar_generator_edit', ['id' => $calendar->getId()->toRfc4122()]);
            }
        }

        return $this->renderForm($centre, null, $values, $dateRows, $periodRows, $sequenceRows, $errors);
    }

    #[Route('/{id}/editar', name: 'app_utilities_calendar_generator_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $calendar = $this->requireOwn($id, $centre);

        $values       = $this->valuesFor($calendar);
        $dateRows     = $this->dates->rowsFor($calendar);
        $periodRows   = $this->periods->rowsFor($calendar);
        $sequenceRows = $this->sequences->rowsFor($calendar);
        $errors       = [];

        if ($request->isMethod('POST')) {
            $this->checkToken($request, 'utilities_calendar_' . $id);
            [$values, $dateRows, $periodRows, $sequenceRows, $errors, $data] = $this->readForm($request, $centre);
            if ($data !== null) {
                $year = $this->academicYears->findByCentreAndId($centre, $data['academicYear']) ?? throw $this->createNotFoundException();
                $calendar->setAcademicYear($year);
                $this->applyCommonFields($calendar, $data);
                $this->dates->reconcile($calendar, $data['dates']);
                $this->periods->reconcile($calendar, $data['periods']);
                $this->sequences->reconcile($calendar, $data['sequences']);
                $this->em->flush();
                $this->addFlash('success', $this->t('flash.saved'));

                if ($request->request->getString('action') === 'save_and_pdf') {
                    return $this->redirectToRoute('app_utilities_calendar_generator_pdf', ['id' => $id]);
                }

                return $this->redirectToRoute('app_utilities_calendar_generator_edit', ['id' => $id]);
            }
        }

        return $this->renderForm($centre, $calendar, $values, $dateRows, $periodRows, $sequenceRows, $errors);
    }

    #[Route('/{id}/duplicar', name: 'app_utilities_calendar_generator_duplicate', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function duplicate(string $id, Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $calendar = $this->requireOwn($id, $centre);
        $this->checkToken($request, 'utilities_calendar_duplicate_' . $id);

        $data           = $this->dataFromCalendar($calendar);
        $data['title'] .= ' ' . $this->t('duplicate_suffix');
        $copy           = $this->create($centre, $calendar->getAcademicYear(), $data);
        $this->addFlash('success', $this->t('flash.duplicated'));

        return $this->redirectToRoute('app_utilities_calendar_generator_edit', ['id' => $copy->getId()->toRfc4122()]);
    }

    #[Route('/{id}/exportar', name: 'app_utilities_calendar_generator_export', requirements: ['id' => Requirement::UUID])]
    public function export(string $id, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $calendar = $this->requireOwn($id, $centre);
        $json     = json_encode(['version' => 1, 'calendar' => $this->exportPayload($this->dataFromCalendar($calendar))],
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        $response = new Response($json);
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $this->slug($calendar->getTitle()) . '.json',
        ));

        return $response;
    }

    #[Route('/importar', name: 'app_utilities_calendar_generator_import', methods: ['GET', 'POST'])]
    public function import(Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $academicYear = $request->query->getString('curso') ?: ($this->tenantContext->getViewYear($centre) ?? $centre->getActiveAcademicYear())?->getId()->toRfc4122() ?? '';
        $errors       = [];

        if ($request->isMethod('POST')) {
            $this->checkToken($request, 'utilities_calendar_import');
            $academicYear = $request->request->getString('academicYear');
            $year         = $this->academicYears->findByCentreAndId($centre, $academicYear);
            if ($year === null) {
                $errors['academicYear'] = $this->t('form.error.academic_year');
            }

            $file = $request->files->get('json');
            $data = null;
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                $errors['file'] = $this->uploadLimits->fileProblem($file) ?? $this->t('form.error.import_file');
            } else {
                $content = @file_get_contents($file->getPathname());
                $data    = $this->readImportPayload($content !== false ? json_decode($content, true) : null);
                if ($data === null) {
                    $errors['file'] = $this->t('form.error.import_invalid');
                }
            }

            if ($errors === [] && $data !== null) {
                $calendar = $this->create($centre, $year, $data);
                $this->addFlash('success', $this->t('flash.imported'));

                return $this->redirectToRoute('app_utilities_calendar_generator_edit', ['id' => $calendar->getId()->toRfc4122()]);
            }
        }

        return $this->render('utilities/calendar_generator/import.html.twig', [
            'centre'        => $centre,
            'academicYear'  => $academicYear,
            'academicYears' => $this->academicYears->findByCentreOrderedByName($centre),
            'errors'        => $errors,
        ], new Response(status: $errors === [] ? 200 : 422));
    }

    #[Route('/{id}/eliminar', name: 'app_utilities_calendar_generator_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(string $id, Request $request, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $calendar = $this->requireOwn($id, $centre);
        $this->checkToken($request, 'utilities_calendar_' . $id);
        $this->em->remove($calendar);
        $this->em->flush();
        $this->addFlash('success', $this->t('flash.deleted'));

        return $this->redirectToRoute('app_utilities_calendar_generator_index');
    }

    #[Route('/{id}/pdf', name: 'app_utilities_calendar_generator_pdf', requirements: ['id' => Requirement::UUID])]
    public function pdf(string $id, #[CurrentCentre] EducationalCentre $centre): Response
    {
        $calendar = $this->requireOwn($id, $centre);
        $data     = $this->pdfBuilder->build($calendar);

        return $this->pdf->render('utilities/pdf/calendar.html.twig', [
            'centre'   => $calendar->getEducationalCentre(),
            'calendar' => $calendar,
            'data'     => $data,
        ], $calendar->getTitle(), $this->slug($calendar->getTitle()) . '.pdf',
            inline: true,
            orientation: $calendar->getOrientation()->pdfCode(),
            centre: $calendar->getEducationalCentre(),
            reportType: 'printable_calendar',
            showHeader: $calendar->isShowHeader(),
            showFooter: $calendar->isShowFooter(),
        );
    }

    /**
     * The dates each item of a sequence would get — the form asks for them (JSON) while a sequence
     * is being filled in, sending the form as it is (`secuencia` is the index of the sequence in
     * `sequences`): the periods of the form matter too, for a sequence that skips them. Nothing is
     * stored (the periods are only turned into transient objects to calculate their days). The
     * academic year must belong to the current centre.
     */
    #[Route('/fechas-secuencia', name: 'app_utilities_calendar_generator_sequence_dates', methods: ['POST'])]
    public function sequenceDates(Request $request, #[CurrentCentre] EducationalCentre $centre): JsonResponse
    {
        $year = $this->academicYears->findByCentreAndId($centre, $request->request->getString('academicYear')) ?? throw $this->createNotFoundException();
        $raw  = $request->request->all('sequences')[$request->request->getString('secuencia')] ?? null;
        if (!\is_array($raw)) {
            throw $this->createNotFoundException();
        }

        $weekdayHours = [];
        foreach (PrintableCalendarInput::WEEKDAY_KEYS as $iso => $field) {
            $weekdayHours[$iso] = \is_string($raw[$field] ?? null) ? $raw[$field] : '';
        }
        $itemHours = [];
        foreach (\is_array($raw['items'] ?? null) ? \array_slice($raw['items'], 0, 200) : [] as $item) {
            $itemHours[] = \is_array($item) && \is_string($item['hours'] ?? null) ? $item['hours'] : '';
        }

        $excluded = [];
        if (($raw['excludePeriods'] ?? '') === '1') {
            [, $periods] = $this->periods->read($request->request->all('periods'));
            $transient   = new PrintableCalendar($centre, $year, $this->teacher(), '');
            $this->periods->apply($transient, $periods);
            $excluded = $this->pdfBuilder->periodDates($transient);
        }

        return $this->json($this->sequences->preview($year, \is_string($raw['startDate'] ?? null) ? $raw['startDate'] : '', $weekdayHours, $itemHours, $excluded));
    }

    private function requireOwn(string $id, EducationalCentre $centre): PrintableCalendar
    {
        return $this->calendars->findByOwnerAndId($this->teacher(), $centre, $id) ?? throw $this->createNotFoundException();
    }

    /**
     * A new calendar of the current teacher with these data, saved.
     *
     * @param CalendarData|FormData $data
     */
    private function create(EducationalCentre $centre, AcademicYear $year, array $data): PrintableCalendar
    {
        $calendar = new PrintableCalendar($centre, $year, $this->teacher(), $data['title']);
        $this->applyCommonFields($calendar, $data);
        $this->dates->apply($calendar, $data['dates']);
        $this->periods->apply($calendar, $data['periods']);
        $this->sequences->apply($calendar, $data['sequences']);
        $this->em->persist($calendar);
        $this->em->flush();

        return $calendar;
    }

    /**
     * The same shape as readForm()'s parsed data, from an existing calendar (for duplicate() and export()).
     *
     * @return CalendarData
     */
    private function dataFromCalendar(PrintableCalendar $calendar): array
    {
        return [
            'title'              => $calendar->getTitle(),
            'description'        => $calendar->getDescription(),
            'startDate'          => $calendar->getStartDate(),
            'endDate'            => $calendar->getEndDate(),
            'nonWorkingDayColor' => $calendar->getNonWorkingDayColor(),
            'weekendColor'       => $calendar->getWeekendColor(),
            'orientation'        => $calendar->getOrientation(),
            'fontSizeScale'      => $calendar->getFontSizeScale(),
            'showHeader'         => $calendar->isShowHeader(),
            'showFooter'         => $calendar->isShowFooter(),
            'dates'              => $this->dates->dataFromCalendar($calendar),
            'sequences'          => $this->sequences->dataFromCalendar($calendar),
            'periods'            => $this->periods->dataFromCalendar($calendar),
        ];
    }

    /**
     * @param CalendarData $data
     * @return array<string, mixed>
     */
    private function exportPayload(array $data): array
    {
        return [
            'title'              => $data['title'],
            'description'        => $data['description'],
            'startDate'          => $data['startDate']?->format('Y-m-d'),
            'endDate'            => $data['endDate']?->format('Y-m-d'),
            'nonWorkingDayColor' => $data['nonWorkingDayColor'],
            'weekendColor'       => $data['weekendColor'],
            'orientation'        => $data['orientation']->value,
            'fontSizeScale'      => $data['fontSizeScale'],
            'showHeader'         => $data['showHeader'],
            'showFooter'         => $data['showFooter'],
            'dates'              => $this->dates->exportPayload($data['dates']),
            'sequences'          => $this->sequences->exportPayload($data['sequences']),
            'periods'            => $this->periods->exportPayload($data['periods']),
        ];
    }

    /**
     * The inverse of exportPayload(), from an untrusted decoded JSON value: validates every field from scratch (never trust that
     * an uploaded file matches what export() produces). Null if anything is wrong.
     *
     * @return CalendarData|null
     */
    private function readImportPayload(mixed $decoded): ?array
    {
        if (!\is_array($decoded) || !\is_array($decoded['calendar'] ?? null)) {
            return null;
        }
        $c = $decoded['calendar'];

        $title = \is_string($c['title'] ?? null) ? trim($c['title']) : '';
        if ($title === '' || mb_strlen($title) > 255) {
            return null;
        }

        $startDate          = PrintableCalendarInput::importDate($c['startDate'] ?? null);
        $endDate            = PrintableCalendarInput::importDate($c['endDate'] ?? null);
        $nonWorkingDayColor = PrintableCalendarInput::importColor($c['nonWorkingDayColor'] ?? null);
        $weekendColor       = PrintableCalendarInput::importColor($c['weekendColor'] ?? null);
        $orientation        = \is_string($c['orientation'] ?? null) ? PrintableCalendarOrientation::tryFrom($c['orientation']) : null;
        $fontSizeScale      = \is_int($c['fontSizeScale'] ?? null) ? $c['fontSizeScale'] : null;
        if ($startDate === false || $endDate === false || ($startDate !== null && $endDate !== null && $endDate < $startDate)
            || $nonWorkingDayColor === false || $weekendColor === false || $orientation === null
            || $fontSizeScale === null || $fontSizeScale < 50 || $fontSizeScale > 200) {
            return null;
        }

        // `showHours` was a calendar-level flag before it moved to each period: files exported back then still carry it, and it
        // becomes the default of every period that doesn't set its own.
        foreach (['showHeader', 'showFooter', 'showHours'] as $flag) {
            if (isset($c[$flag]) && !\is_bool($c[$flag])) {
                return null;
            }
        }

        $dates     = $this->dates->parseImport($c['dates'] ?? null);
        $periods   = $this->periods->parseImport($c['periods'] ?? null, ($c['showHours'] ?? true) === true);
        $sequences = $this->sequences->parseImport($c['sequences'] ?? null); // files exported before sequences existed carry none
        if ($dates === null || $periods === null || $sequences === null) {
            return null;
        }

        return [
            'title'              => $title,
            'description'        => \is_string($c['description'] ?? null) && trim($c['description']) !== '' ? $c['description'] : null,
            'startDate'          => $startDate,
            'endDate'            => $endDate,
            'nonWorkingDayColor' => $nonWorkingDayColor,
            'weekendColor'       => $weekendColor,
            'orientation'        => $orientation,
            'fontSizeScale'      => $fontSizeScale,
            'showHeader'         => (bool) ($c['showHeader'] ?? true),
            'showFooter'         => (bool) ($c['showFooter'] ?? true),
            'dates'              => $dates,
            'sequences'          => $sequences,
            'periods'            => $periods,
        ];
    }

    /** @return Values */
    private function blankValues(): array
    {
        return [
            'title'              => '',
            'description'        => '',
            'academicYear'       => '',
            'startDate'          => '',
            'endDate'            => '',
            'nonWorkingDayColor' => PrintableCalendar::DEFAULT_NON_WORKING_DAY_COLOR,
            'weekendColor'       => PrintableCalendar::DEFAULT_WEEKEND_COLOR,
            'orientation'        => PrintableCalendarOrientation::Portrait->value,
            'fontSizeScale'      => '100',
            'showHeader'         => '1',
            'showFooter'         => '1',
        ];
    }

    /** @return Values */
    private function valuesFor(PrintableCalendar $calendar): array
    {
        return [
            'title'              => $calendar->getTitle(),
            'description'        => $calendar->getDescription() ?? '',
            'academicYear'       => $calendar->getAcademicYear()->getId()->toRfc4122(),
            'startDate'          => $calendar->getStartDate()?->format('Y-m-d') ?? '',
            'endDate'            => $calendar->getEndDate()?->format('Y-m-d') ?? '',
            'nonWorkingDayColor' => $calendar->getNonWorkingDayColor() ?? PrintableCalendar::DEFAULT_NON_WORKING_DAY_COLOR,
            'weekendColor'       => $calendar->getWeekendColor() ?? PrintableCalendar::DEFAULT_WEEKEND_COLOR,
            'orientation'        => $calendar->getOrientation()->value,
            'fontSizeScale'      => (string) $calendar->getFontSizeScale(),
            'showHeader'         => $calendar->isShowHeader() ? '1' : '',
            'showFooter'         => $calendar->isShowFooter() ? '1' : '',
        ];
    }

    /**
     * @return array{0: Values, 1: list<DateRow>, 2: list<PeriodRow>, 3: list<SequenceRow>, 4: array<string, string>, 5: FormData|null}
     */
    private function readForm(Request $request, EducationalCentre $centre): array
    {
        $values = [
            'title'              => trim($request->request->getString('title')),
            'description'        => trim($request->request->getString('description')),
            'academicYear'       => $request->request->getString('academicYear'),
            'startDate'          => $request->request->getString('startDate'),
            'endDate'            => $request->request->getString('endDate'),
            'nonWorkingDayColor' => $request->request->getString('nonWorkingDayColor'),
            'weekendColor'       => $request->request->getString('weekendColor'),
            'orientation'        => $request->request->getString('orientation'),
            'fontSizeScale'      => $request->request->getString('fontSizeScale'),
            'showHeader'         => $request->request->getString('showHeader') === '1' ? '1' : '',
            'showFooter'         => $request->request->getString('showFooter') === '1' ? '1' : '',
        ];
        $errors = [];

        if ($values['title'] === '') {
            $errors['title'] = $this->t('form.error.title');
        }
        if ($this->academicYears->findByCentreAndId($centre, $values['academicYear']) === null) {
            $errors['academicYear'] = $this->t('form.error.academic_year');
        }
        $startDate = PrintableCalendarInput::parseDate($values['startDate']);
        $endDate   = PrintableCalendarInput::parseDate($values['endDate']);
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            $errors['endDate'] = $this->t('form.error.end_before_start');
        }
        foreach (['nonWorkingDayColor', 'weekendColor'] as $field) {
            if (!PrintableCalendarInput::validColor($values[$field])) {
                $errors[$field] = $this->t('form.error.color');
            }
        }
        $orientation = PrintableCalendarOrientation::tryFrom($values['orientation']);
        if ($orientation === null) {
            $errors['orientation'] = $this->t('form.error.orientation');
        }
        $fontSizeScale = filter_var($values['fontSizeScale'], \FILTER_VALIDATE_INT);
        if ($fontSizeScale === false || $fontSizeScale < 50 || $fontSizeScale > 200) {
            $errors['fontSizeScale'] = $this->t('form.error.font_size_scale');
        }

        [$dateRows, $dates, $dateErrors]             = $this->dates->read($request->request->all('dates'));
        [$periodRows, $periods, $periodErrors]       = $this->periods->read($request->request->all('periods'));
        [$sequenceRows, $sequences, $sequenceErrors] = $this->sequences->read($request->request->all('sequences'));
        $errors += $dateErrors + $periodErrors + $sequenceErrors;

        if ($errors !== [] || $orientation === null || $fontSizeScale === false) {
            return [$values, $dateRows, $periodRows, $sequenceRows, $errors, null];
        }

        return [$values, $dateRows, $periodRows, $sequenceRows, $errors, [
            'title'              => $values['title'],
            'description'        => $values['description'] === '' ? null : $values['description'],
            'academicYear'       => $values['academicYear'],
            'startDate'          => $startDate,
            'endDate'            => $endDate,
            'nonWorkingDayColor' => $values['nonWorkingDayColor'] === PrintableCalendar::DEFAULT_NON_WORKING_DAY_COLOR ? null : $values['nonWorkingDayColor'],
            'weekendColor'       => $values['weekendColor'] === PrintableCalendar::DEFAULT_WEEKEND_COLOR ? null : $values['weekendColor'],
            'orientation'        => $orientation,
            'fontSizeScale'      => $fontSizeScale,
            'showHeader'         => $values['showHeader'] === '1',
            'showFooter'         => $values['showFooter'] === '1',
            'dates'              => $dates,
            'sequences'          => $sequences,
            'periods'            => $periods,
        ]];
    }

    /** @param CalendarData|FormData $data */
    private function applyCommonFields(PrintableCalendar $calendar, array $data): void
    {
        $calendar->setTitle($data['title']);
        $calendar->setDescription($data['description']);
        $calendar->setStartDate($data['startDate']);
        $calendar->setEndDate($data['endDate']);
        $calendar->setNonWorkingDayColor($data['nonWorkingDayColor']);
        $calendar->setWeekendColor($data['weekendColor']);
        $calendar->setOrientation($data['orientation']);
        $calendar->setFontSizeScale($data['fontSizeScale']);
        $calendar->setShowHeader($data['showHeader']);
        $calendar->setShowFooter($data['showFooter']);
    }

    /**
     * @param Values               $values
     * @param list<DateRow>        $dateRows
     * @param list<PeriodRow>      $periodRows
     * @param list<SequenceRow>    $sequenceRows
     * @param array<string, string> $errors
     */
    private function renderForm(EducationalCentre $centre, ?PrintableCalendar $calendar, array $values, array $dateRows, array $periodRows, array $sequenceRows, array $errors): Response
    {
        return $this->render('utilities/calendar_generator/form.html.twig', [
            'centre'        => $centre,
            'calendar'      => $calendar,
            'values'        => $values,
            'dateRows'      => [...$dateRows, $this->dates->blankRow(), $this->dates->blankRow()],
            'periodRows'    => [...$periodRows, $this->periods->blankRow()],
            'sequenceRows'  => [...$sequenceRows, $this->sequences->blankRow()],
            'errors'        => $errors,
            'academicYears' => $this->academicYears->findByCentreOrderedByName($centre),
            'modes'         => PrintableCalendarPeriodMode::cases(),
            'orientations'  => PrintableCalendarOrientation::cases(),
        ], new Response(status: $errors === [] ? 200 : 422));
    }

    private function translationDomain(): string
    {
        return 'utilities';
    }

    private function teacher(): Teacher
    {
        $user = $this->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function slug(string $text): string
    {
        $slug = strtr(mb_strtolower($text), 'áéíóúñü', 'aeiounu');
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'calendario';

        return trim($slug, '-') ?: 'calendario';
    }
}
