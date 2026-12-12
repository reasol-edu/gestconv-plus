<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\DailyNote;
use App\Entity\EducationalCentre;
use App\Entity\IncidentReport;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\StudentExit;
use App\Entity\StudentPriorityPass;
use App\Entity\StudentReferral;
use App\Entity\Teacher;
use App\Repository\DailyNoteRepository;
use App\Repository\IncidentReportRepository;
use App\Repository\SanctionRepository;
use App\Repository\StudentExitRepository;
use App\Repository\StudentPriorityPassRepository;
use App\Repository\StudentReferralRepository;
use App\Service\Pdf\StudentReportPdf;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Todos los datos que la aplicación guarda de un estudiante en un centro, para entregárselos a quien los pida (derecho de
 * acceso del RGPD): un JSON con la ficha y, por curso, sus partes, sanciones, notas diarias, salidas del aula y pases de
 * prioridad; un informe de convivencia en PDF de cada curso en que ha estado, y los ficheros adjuntos a las tareas de sus
 * sanciones. Devuelve las entradas del ZIP ({@see AttachmentZipExporter}).
 */
final class StudentDataExporter
{
    // Lo ya leído del alumno que se está exportando: cada dato se pide varias veces al armar el fichero (cursos, JSON, adjuntos) y se
    // resuelve una sola. Se vacía al empezar y al acabar cada exportación.

    /** @var list<IncidentReport>|null */
    private ?array $reportsMemo = null;
    /** @var list<Sanction>|null */
    private ?array $sanctionsMemo = null;
    /** @var list<DailyNote>|null */
    private ?array $notesMemo = null;
    /** @var list<StudentExit>|null */
    private ?array $exitsMemo = null;
    /** @var list<StudentPriorityPass>|null */
    private ?array $passesMemo = null;
    /** @var list<StudentReferral>|null */
    private ?array $visitsMemo = null;

    public function __construct(
        private readonly StudentReferralRepository $visitRepository,
        private readonly IncidentReportRepository $reportRepository,
        private readonly SanctionRepository $sanctionRepository,
        private readonly DailyNoteRepository $noteRepository,
        private readonly StudentExitRepository $exitRepository,
        private readonly StudentPriorityPassRepository $passRepository,
        private readonly StudentReportPdf $reportPdf,
        private readonly ClockInterface $clock,
    ) {}

    /** @return list<array{name: string, content: string}> */
    public function entries(Student $student, EducationalCentre $centre, Teacher $viewer): array
    {
        $this->forget();
        try {
            return $this->buildEntries($student, $centre, $viewer);
        } finally {
            $this->forget();
        }
    }

    private function forget(): void
    {
        $this->reportsMemo = $this->sanctionsMemo = $this->notesMemo = $this->exitsMemo = $this->passesMemo = $this->visitsMemo = null;
    }

    /** @return list<array{name: string, content: string}> */
    private function buildEntries(Student $student, EducationalCentre $centre, Teacher $viewer): array
    {
        $years = $this->yearsOf($student, $centre);

        $entries = [[
            'name'    => 'datos.json',
            'content' => json_encode($this->data($student, $centre, $years), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR),
        ]];

        $slugger = new AsciiSlugger('es');
        foreach ($years as $year) {
            $entries[] = [
                'name'    => 'informes/convivencia-' . $slugger->slug($year->getName())->lower() . '.pdf',
                'content' => (string) $this->reportPdf->render($viewer, $centre, $student, $year, inline: false)->getContent(),
            ];
        }

        foreach ($this->sanctions($student, $centre) as $sanction) {
            foreach ($sanction->getTasks() as $task) {
                foreach ($task->getAttachments() as $attachment) {
                    $entries[] = [
                        'name'    => sprintf('adjuntos/%s/%s', $sanction->getCreatedAt()->format('Y-m-d'), $attachment->getFilename()),
                        'content' => $attachment->getContent(),
                    ];
                }
            }
        }

        return $entries;
    }

    public function filename(Student $student): string
    {
        return sprintf('datos-%s.zip', (new AsciiSlugger('es'))->slug($student->getName()->full())->lower());
    }

    /**
     * Los cursos del centro en los que el estudiante tiene grupo o algún registro, del más antiguo al más reciente.
     *
     * @return list<AcademicYear>
     */
    private function yearsOf(Student $student, EducationalCentre $centre): array
    {
        /** @var array<string, AcademicYear> $years */
        $years = [];
        $add   = static function (AcademicYear $year) use (&$years, $centre): void {
            if ($year->getEducationalCentre() === $centre) {
                $years[$year->getId()->toRfc4122()] = $year;
            }
        };

        foreach ($student->getGroups() as $group) {
            $add($group->getAcademicYear());
        }
        foreach ($this->reports($student, $centre) as $report) {
            $add($report->getAcademicYear());
        }
        foreach ($this->sanctions($student, $centre) as $sanction) {
            $add($sanction->getAcademicYear());
        }
        foreach ($this->visits($student, $centre) as $visit) {
            $add($visit->getAcademicYear());
        }

        $years = array_values($years);
        usort($years, static fn (AcademicYear $a, AcademicYear $b): int => $a->getStartDate() <=> $b->getStartDate());

        return $years;
    }

    /**
     * @param list<AcademicYear> $years
     * @return array<string, mixed>
     */
    private function data(Student $student, EducationalCentre $centre, array $years): array
    {
        $groups = [];
        foreach ($student->getGroups() as $group) {
            if ($group->getAcademicYear()->getEducationalCentre() === $centre) {
                $groups[] = ['curso_academico' => $group->getAcademicYear()->getName(), 'curso' => $group->getCourse()->getName(), 'grupo' => $group->getName()];
            }
        }

        $courses = [];
        foreach ($years as $year) {
            $courses[] = [
                'curso_academico'   => $year->getName(),
                'partes'            => array_map($this->report(...), $this->inYear($this->reports($student, $centre), $year)),
                'sanciones'         => array_map($this->sanction(...), $this->inYear($this->sanctions($student, $centre), $year)),
                'notas_diarias'     => array_map($this->note(...), $this->inYear($this->notes($student, $centre), $year)),
                'salidas_del_aula'  => array_map($this->exit(...), $this->inYear($this->exits($student, $centre), $year)),
                'pases_prioridad'   => array_map($this->pass(...), $this->inYear($this->passes($student, $centre), $year)),
                'atencion_en_destinos_de_expulsion' => array_map($this->visit(...), $this->inYear($this->visits($student, $centre), $year)),
            ];
        }

        return [
            'generado'   => $this->clock->now()->format(\DATE_ATOM),
            'centro'     => $centre->getName(),
            'estudiante' => [
                'nombre'             => $student->getName()->full(),
                'identificador'      => $student->getStudentId(),
                'observaciones'      => $student->getDetails(),
                'tutor_legal_1'      => ['nombre' => $student->getTutorName1(), 'correo' => $student->getTutorEmail1()],
                'tutor_legal_2'      => ['nombre' => $student->getTutorName2(), 'correo' => $student->getTutorEmail2()],
                'telefonos'          => [
                    ['telefono' => $student->getContactPhone1(), 'notas' => $student->getContactPhone1Notes()],
                    ['telefono' => $student->getContactPhone2(), 'notas' => $student->getContactPhone2Notes()],
                    ['telefono' => $student->getContactPhone3(), 'notas' => $student->getContactPhone3Notes()],
                ],
            ],
            'grupos'     => $groups,
            'cursos'     => $courses,
        ];
    }

    /**
     * @template T of IncidentReport|Sanction|DailyNote|StudentExit|StudentPriorityPass|StudentReferral
     * @param list<T> $items
     * @return list<T>
     */
    private function inYear(array $items, AcademicYear $year): array
    {
        return array_values(array_filter($items, static fn (IncidentReport|Sanction|DailyNote|StudentExit|StudentPriorityPass|StudentReferral $item): bool => $item->getAcademicYear() === $year));
    }

    /** @return list<StudentReferral> */
    private function visits(Student $student, EducationalCentre $centre): array
    {
        return $this->visitsMemo ??= array_values(array_filter($this->visitRepository->findAllForStudent($student), static fn (StudentReferral $v): bool => $v->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return array<string, mixed> */
    private function visit(StudentReferral $visit): array
    {
        return [
            'fecha'               => $visit->getDate()->format('Y-m-d'),
            'destino'             => $visit->getReferralPost()->getName(),
            'grupo'               => $visit->getGroup()->getName(),
            'parte'               => $visit->getIncidentReport()?->getNumber(),
            'estado'              => $visit->getStatus()->value,
            'llegada'             => $this->date($visit->getArrivedAt()),
            'salida'              => $this->date($visit->getLeftAt()),
            'tareas_realizadas'   => $visit->getTasksDone()?->value,
            'observaciones'       => $visit->getObservations(),
            'atendido_por'        => $visit->getAttendedBy()?->getName()->full(),
        ];
    }

    /** @return list<IncidentReport> */
    private function reports(Student $student, EducationalCentre $centre): array
    {
        return $this->reportsMemo ??= array_values(array_filter($this->reportRepository->findAllForStudent($student), static fn (IncidentReport $r): bool => $r->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return list<Sanction> */
    private function sanctions(Student $student, EducationalCentre $centre): array
    {
        return $this->sanctionsMemo ??= array_values(array_filter($this->sanctionRepository->findAllForStudent($student), static fn (Sanction $s): bool => $s->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return list<DailyNote> */
    private function notes(Student $student, EducationalCentre $centre): array
    {
        return $this->notesMemo ??= array_values(array_filter($this->noteRepository->findAllForStudent($student), static fn (DailyNote $n): bool => $n->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return list<StudentExit> */
    private function exits(Student $student, EducationalCentre $centre): array
    {
        return $this->exitsMemo ??= array_values(array_filter($this->exitRepository->findAllForStudent($student), static fn (StudentExit $e): bool => $e->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return list<StudentPriorityPass> */
    private function passes(Student $student, EducationalCentre $centre): array
    {
        return $this->passesMemo ??= array_values(array_filter($this->passRepository->findAllForStudent($student), static fn (StudentPriorityPass $p): bool => $p->getAcademicYear()->getEducationalCentre() === $centre));
    }

    /** @return array<string, mixed> */
    private function report(IncidentReport $report): array
    {
        return [
            'numero'              => $report->getNumber(),
            'fecha'               => $this->date($report->getOccurredAt()),
            'registrado'          => $this->date($report->getCreatedAt()),
            'registrado_por'      => $report->getRegisteredBy()->getName()->full(),
            'grupo'               => $report->getGroup()->getName(),
            'lugar'               => $report->getLocation()?->getName(),
            'conductas'           => array_values(array_map(static fn ($b): string => $b->getName(), $report->getBehaviors()->toArray())),
            'descripcion'         => $report->getDescription(),
            'expulsado_de_clase'  => $report->isExpelledFromClass(),
            'tareas_encargadas'   => $report->getAssignedTasks(),
            'tareas_realizadas'   => $report->getTasksCompleted()?->value,
            'prescrito'           => $this->date($report->getPrescribedAt()),
            'notificado'          => $report->isNotified(),
            'comunicaciones'      => array_values(array_map($this->communication(...), $report->getCommunications()->toArray())),
            'observaciones'       => array_values(array_map(fn ($o): array => ['fecha' => $this->date($o->getRegisteredAt()), 'autor' => $o->getRegisteredBy()->getName()->full(), 'texto' => $o->getText()], $report->getObservations()->toArray())),
        ];
    }

    /** @return array<string, mixed> */
    private function sanction(Sanction $sanction): array
    {
        return [
            'fecha'               => $this->date($sanction->getCreatedAt()),
            'registrada_por'      => $sanction->getRegisteredBy()->getName()->full(),
            'grupo'               => $sanction->getGroup()->getName(),
            'partes'              => array_values(array_map(static fn (IncidentReport $r): int => $r->getNumber(), $sanction->getReports()->toArray())),
            'medidas'             => array_values(array_map(static fn ($m): string => $m->getName(), $sanction->getMeasures()->toArray())),
            'detalle'             => $sanction->getDetails(),
            'sin_medida'          => $sanction->isNoMeasureApplied() ? ($sanction->getNoMeasureReason() ?? '') : null,
            'desde'               => $this->date($sanction->getEffectiveFrom()),
            'hasta'               => $this->date($sanction->getEffectiveTo()),
            'prescrita'           => $this->date($sanction->getPrescribedAt()),
            'notificada'          => $sanction->isNotified(),
            'medidas_eficaces'    => $sanction->getMeasuresEffective(),
            'familia_reclama'     => $sanction->isFamilyClaimed(),
            'actitud_familia'     => $sanction->getFamilyClaimAttitude(),
            'tareas'              => array_values(array_map(fn ($t): array => [
                'docente'     => $t->getGroupTeacher()->getTeacher()->getName()->full(),
                'materia'     => $t->getGroupTeacher()->getSubject(),
                'descripcion' => $t->getDescription(),
                'no_procede'  => $t->isNotApplicable(),
                'completada'  => $this->date($t->getCompletedAt()),
                'adjuntos'    => array_values(array_map(static fn ($a): string => $a->getFilename(), $t->getAttachments()->toArray())),
            ], $sanction->getTasks()->toArray())),
            'comunicaciones'      => array_values(array_map($this->communication(...), $sanction->getCommunications()->toArray())),
            'observaciones'       => array_values(array_map(fn ($o): array => ['fecha' => $this->date($o->getRegisteredAt()), 'autor' => $o->getRegisteredBy()->getName()->full(), 'texto' => $o->getText()], $sanction->getObservations()->toArray())),
        ];
    }

    /** @return array<string, mixed> */
    private function communication(Communication $communication): array
    {
        return [
            'fecha'       => $this->date($communication->getPerformedAt()),
            'medio'       => $communication->getMethod()->getName(),
            'realizada_por' => $communication->getPerformedBy()->getName()->full(),
            'resultado'   => $communication->getResult()->value,
            'descripcion' => $communication->getDescription(),
        ];
    }

    /** @return array<string, mixed> */
    private function note(DailyNote $note): array
    {
        return [
            'fecha'          => $this->date($note->getOccurredAt()),
            'tipo'           => $note->getType()->getName(),
            'grupo'          => $note->getGroup()->getName(),
            'registrada_por' => $note->getRegisteredBy()->getName()->full(),
            'observaciones'  => $note->getObservations(),
            'activa'         => $note->isActive(),
        ];
    }

    /** @return array<string, mixed> */
    private function exit(StudentExit $exit): array
    {
        return [
            'salida'        => $this->date($exit->getExitedAt()),
            'regreso'       => $this->date($exit->getReturnedAt()),
            'motivo'        => $exit->getReason()->getName(),
            'grupo'         => $exit->getGroup()->getName(),
            'autorizada_por' => $exit->getAuthorizedBy()->getName()->full(),
            'observaciones' => $exit->getObservations(),
        ];
    }

    /** @return array<string, mixed> */
    private function pass(StudentPriorityPass $pass): array
    {
        return [
            'fecha'       => $this->date($pass->getGrantedAt()),
            'concedido_por' => $pass->getGrantedBy()?->getName()->full(),
            'descripcion' => $pass->getDescription(),
        ];
    }

    private function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->format(\DATE_ATOM);
    }
}
