<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\ExitReason;
use App\Entity\Group;
use App\Entity\Student;
use App\Entity\StudentExit;
use App\Entity\Teacher;
use App\Repository\StudentExitRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Alta de las salidas del aula. */
final class StudentExitRegistrar
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StudentExitRepository $exits,
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Autoriza la salida, o devuelve null si el estudiante ya tiene una abierta. Se bloquea al estudiante y se mira dentro de
     * la misma transacción: dos docentes que lo autorizan a la vez no pueden crear dos.
     */
    public function authorize(AcademicYear $year, Student $student, Group $group, ExitReason $reason, ?string $observations, Teacher $authorizedBy): ?StudentExit
    {
        $exit = $this->em->wrapInTransaction(function () use ($year, $student, $group, $reason, $observations, $authorizedBy): ?StudentExit {
            $this->em->lock($student, LockMode::PESSIMISTIC_WRITE);
            if ($this->exits->isOut($student, $year)) {
                return null;
            }

            $exit = (new StudentExit())
                ->setAcademicYear($year)
                ->setStudent($student)
                ->setGroup($group)
                ->setReason($reason)
                ->setObservations($observations)
                ->setAuthorizedBy($authorizedBy);
            $this->em->persist($exit);

            return $exit;
        });

        if ($exit !== null) {
            $this->activityLog->log('student_exit.created', [
                'entityId'  => $exit->getId()->toRfc4122(),
                'studentId' => $student->getId()->toRfc4122(),
                'groupId'   => $group->getId()->toRfc4122(),
                'reasonId'  => $reason->getId()->toRfc4122(),
            ]);
        }

        return $exit;
    }
}
