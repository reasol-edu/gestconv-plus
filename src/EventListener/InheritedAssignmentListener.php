<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Repository\TeacherSubstitutionRepository;
use App\Service\TeacherReplacement;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Clock\ClockInterface;

/**
 * Cuando un docente deja de tener algo que heredó en una sustitución en curso (se le quita a mano, al importar, al terminar otra
 * sustitución…), se anota en ella: si más tarde se le vuelve a dar, es suyo y terminar la sustitución no se lo quita. Se hace aquí y
 * no en cada una de las pantallas que quitan asignaciones.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class InheritedAssignmentListener
{
    public function __construct(
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly ClockInterface $clock,
    ) {}

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em  = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        /** @var array<string, \Closure(Teacher): bool> $has lo que ha cambiado, por clave: si un docente lo sigue teniendo */
        $has = [];
        /** @var array<string, AcademicYear> $years */
        $years = [];

        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $owner = $collection->getOwner();
            if ($owner instanceof TimeSlot) {
                $has[TeacherReplacement::GUARD . $owner->getId()->toRfc4122()] = static fn (Teacher $t): bool => $owner->getGuards()->contains($t);
                $year = $owner->getAcademicYear();
            } elseif ($owner instanceof Group) {
                $has[TeacherReplacement::TUTOR . $owner->getId()->toRfc4122()] = static fn (Teacher $t): bool => $owner->getTutors()->contains($t);
                $year = $owner->getAcademicYear();
            } elseif ($owner instanceof EducationalCentre) {
                foreach (TeacherReplacement::PROFILES as $profile) {
                    $has[TeacherReplacement::PROFILE . $profile] = static fn (Teacher $t): bool => TeacherReplacement::hasProfile($t, $profile, $owner);
                }
                $year = $owner->getActiveAcademicYear();
            } else {
                continue;
            }
            if ($year !== null) {
                $years[$year->getId()->toRfc4122()] = $year;
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if (!$entity instanceof GroupTeacher) {
                continue;
            }
            $group   = $entity->getGroup();
            $subject = $entity->getSubject();
            $has[TeacherReplacement::subjectKey($entity)] = static fn (Teacher $t): bool => $group->getTeacherAssignments()->exists(
                static fn (int $i, GroupTeacher $gt): bool => $gt->getTeacher() === $t && $gt->getSubject() === $subject && !$uow->isScheduledForDelete($gt),
            );
            $years[$group->getAcademicYear()->getId()->toRfc4122()] = $group->getAcademicYear();
        }

        $today = $this->clock->now();
        foreach ($years as $year) {
            foreach ($this->substitutions->findOpenByAcademicYear($year) as $substitution) {
                $lost = array_values(array_filter(
                    $substitution->getInherited(),
                    static fn (string $key): bool => isset($has[$key]) && !$has[$key]($substitution->getSubstitute()),
                ));
                if ($lost !== [] && !$uow->isScheduledForDelete($substitution)) {
                    $substitution->markLost($lost, $today);
                    $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(TeacherSubstitution::class), $substitution);
                }
            }
        }
    }
}
