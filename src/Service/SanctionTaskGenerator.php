<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Sanction;
use App\Entity\SanctionTask;
use App\Repository\TeacherSubstitutionRepository;
use Doctrine\ORM\EntityManagerInterface;

class SanctionTaskGenerator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IncidentEmailNotifier $notifier,
        private readonly FeatureToggle $features,
        private readonly TeacherSubstitutionRepository $substitutions,
    ) {}

    /**
     * Creates one SanctionTask per GroupTeacher currently assigned to the sanction's group,
     * snapshotting the group's teaching assignments at this moment (if a teacher is being
     * substituted, only the substitute's assignment counts). No-op if the sanction's
     * measures don't require dates, if the sanction opts out of requesting tasks, or if tasks already exist for this sanction (subsequent
     * changes to the group's teaching assignments are handled separately by "refrescar
     * materias", not by calling this method again). Also a no-op when the centre has the
     * "tareas de sanción" feature turned off (features.sanction_tasks).
     *
     * @return list<SanctionTask> the tasks created, empty if none were needed
     */
    public function generateFor(Sanction $sanction): array
    {
        // Sin fechas, o con la opción «no solicitar tareas a los docentes», no se genera nada ni se avisa a nadie.
        if (!$sanction->requestsTasks() || !$sanction->getTasks()->isEmpty()) {
            return [];
        }

        if (!$this->features->isEnabledForCentre(Feature::SanctionTasks, $sanction->getGroup()->getAcademicYear()->getEducationalCentre())) {
            return [];
        }

        $tasks = [];
        $group = $sanction->getGroup();
        foreach ($this->substitutions->findOpenStacks($group->getAcademicYear())->taught($group->getTeacherAssignments()) as $groupTeacher) {
            $task = new SanctionTask($sanction, $groupTeacher);
            $this->em->persist($task);
            $tasks[] = $task;
        }

        if ($tasks !== []) {
            $this->em->flush();
            $this->notifier->sanctionTasksAssigned($sanction, $tasks);
        }

        return $tasks;
    }
}
