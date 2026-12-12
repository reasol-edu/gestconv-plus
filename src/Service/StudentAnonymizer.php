<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\DailyNote;
use App\Entity\IncidentReport;
use App\Entity\IncidentReportObservation;
use App\Entity\PersonName;
use App\Entity\Sanction;
use App\Entity\SanctionObservation;
use App\Entity\SanctionTask;
use App\Entity\SanctionTaskAttachment;
use App\Entity\Student;
use App\Entity\StudentExit;
use App\Entity\StudentPriorityPass;
use App\Entity\StudentReferral;
use App\Repository\StudentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Anonimiza al alumnado de un curso ya cerrado (RGPD, limitación del plazo de conservación): el estudiante pasa a llamarse
 * «Estudiante Anonimizado xxxxxx» sin identificador, contactos ni observaciones, y se vacían los textos libres de todo lo suyo (partes,
 * observaciones, comunicaciones, sanciones, tareas, notas diarias, salidas, pases de prioridad y observaciones de los destinos de expulsión); los adjuntos de las tareas se
 * borran y el enlace público de cada sanción deja de valer. Se conservan las fechas, grupos, conductas, medidas y resultados, de
 * modo que las estadísticas no cambian. Solo alcanza a quien no sigue en el centro (no tiene grupo en un curso posterior).
 *
 * Es **irreversible**: quien lo use debe haber advertido de la copia de seguridad previa.
 */
final class StudentAnonymizer
{
    /** Cuántos estudiantes se tratan en cada consulta de actualización. */
    private const int CHUNK = 200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StudentRepository $students,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    /** Si el curso se puede anonimizar: ya terminó y no es el curso activo del centro. */
    public function isAnonymizable(AcademicYear $year): bool
    {
        return $year->getEndDate() < $this->clock->now()->setTime(0, 0, 0)
            && $year->getEducationalCentre()->getActiveAcademicYear() !== $year;
    }

    /** Cuántos estudiantes se anonimizarían. */
    public function count(AcademicYear $year): int
    {
        return count($this->students->findAnonymizableInYear($year));
    }

    /** Anonimiza al alumnado del curso y devuelve cuántos estudiantes han sido. */
    public function anonymize(AcademicYear $year): int
    {
        if (!$this->isAnonymizable($year)) {
            throw new \DomainException('El curso no se puede anonimizar: no ha terminado o es el activo.');
        }

        $students = $this->students->findAnonymizableInYear($year);

        $this->em->wrapInTransaction(function () use ($students): void {
            foreach (array_chunk($students, self::CHUNK) as $chunk) {
                $this->scrubRecords($chunk);
                foreach ($chunk as $student) {
                    $this->scrubStudent($student);
                }
                $this->em->flush();
            }
        });

        return count($students);
    }

    private function scrubStudent(Student $student): void
    {
        $uuid = $student->getId()->toRfc4122();

        $student
            ->setName(new PersonName(
                $this->translator->trans('student.anonymized.first_name', [], 'admin'),
                $this->translator->trans('student.anonymized.last_name', ['%code%' => substr($uuid, 0, 6)], 'admin'),
            ))
            ->setStudentId(StudentRepository::ANONYMIZED_PREFIX . $uuid)
            ->setDetails(null)
            ->setTutorName1(null)->setTutorEmail1(null)
            ->setTutorName2(null)->setTutorEmail2(null)
            ->setContactPhone1(null)->setContactPhone1Notes(null)
            ->setContactPhone2(null)->setContactPhone2Notes(null)
            ->setContactPhone3(null)->setContactPhone3Notes(null);
    }

    /**
     * Vacía los textos libres de todo lo que tiene que ver con los estudiantes dados (consultas de actualización directas: sin
     * cargar cada registro).
     *
     * @param list<Student> $students
     */
    private function scrubRecords(array $students): void
    {
        $placeholder = $this->translator->trans('student.anonymized.text', [], 'admin');
        $reports     = 'EXISTS (SELECT 1 FROM ' . IncidentReport::class . ' r WHERE r = %s AND r.student IN (:students))';
        $sanctions   = 'EXISTS (SELECT 1 FROM ' . Sanction::class . ' x WHERE x = %s AND x.student IN (:students))';

        $this->update('UPDATE ' . IncidentReport::class . ' e SET e.description = :text, e.assignedTasks = NULL WHERE e.student IN (:students)', $students, $placeholder);
        $this->update('UPDATE ' . IncidentReportObservation::class . ' e SET e.text = :text WHERE ' . sprintf($reports, 'e.incidentReport'), $students, $placeholder);
        $this->update('UPDATE ' . Communication::class . ' e SET e.description = NULL WHERE ' . sprintf($reports, 'e.incidentReport'), $students, null);
        $this->update('UPDATE ' . Communication::class . ' e SET e.description = NULL WHERE ' . sprintf($sanctions, 'e.sanction'), $students, null);

        $this->update('DELETE ' . SanctionTaskAttachment::class . ' e WHERE EXISTS (SELECT 1 FROM ' . SanctionTask::class . ' t WHERE t = e.task AND ' . sprintf($sanctions, 't.sanction') . ')', $students, null);
        $this->update('UPDATE ' . SanctionTask::class . ' e SET e.description = NULL WHERE ' . sprintf($sanctions, 'e.sanction'), $students, null);
        $this->update('UPDATE ' . SanctionObservation::class . ' e SET e.text = :text WHERE ' . sprintf($sanctions, 'e.sanction'), $students, $placeholder);
        $this->update('UPDATE ' . Sanction::class . ' e SET e.details = :text, e.noMeasureReason = NULL, e.familyClaimAttitude = NULL, e.shareCode = NULL WHERE e.student IN (:students)', $students, $placeholder);

        $this->update('UPDATE ' . DailyNote::class . ' e SET e.observations = NULL WHERE e.student IN (:students)', $students, null);
        $this->update('UPDATE ' . StudentExit::class . ' e SET e.observations = NULL WHERE e.student IN (:students)', $students, null);
        $this->update('UPDATE ' . StudentReferral::class . ' e SET e.observations = NULL WHERE e.student IN (:students)', $students, null);
        $this->update('UPDATE ' . StudentPriorityPass::class . " e SET e.description = '' WHERE e.student IN (:students)", $students, null);
    }

    /**
     * Ejecuta la consulta con `:students` sustituido por un marcador por estudiante (con el tipo uuid: un array de ids saltaría
     * la conversión del tipo y no coincidiría en las bases de datos que guardan el uuid en binario).
     *
     * @param list<Student> $students
     */
    private function update(string $dql, array $students, ?string $text): void
    {
        $placeholders = [];
        foreach ($students as $i => $student) {
            $placeholders[] = ":sid$i";
        }

        $query = $this->em->createQuery(str_replace(':students', implode(', ', $placeholders), $dql));
        foreach ($students as $i => $student) {
            $query->setParameter("sid$i", $student->getId(), 'uuid');
        }
        if ($text !== null) {
            $query->setParameter('text', $text);
        }
        $query->execute();
    }
}
