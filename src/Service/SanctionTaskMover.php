<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\GroupTeacher;
use App\Entity\SanctionTask;
use App\Repository\SanctionTaskRepository;

/**
 * Pasa las tareas de sanción de una materia de un grupo del docente que la daba al que la da ahora, para que haya una sola por materia y
 * la tenga quien puede rellenarla.
 */
final readonly class SanctionTaskMover
{
    public function __construct(private SanctionTaskRepository $tasks) {}

    /**
     * @param \DateTimeImmutable|null $pendingOn si se da, solo las que faltan por rellenar de sanciones que ese día no han terminado
     */
    public function move(GroupTeacher $from, GroupTeacher $to, ?\DateTimeImmutable $pendingOn = null): void
    {
        foreach ($this->tasks->findByGroupTeacher($from) as $task) {
            $sanction = $task->getSanction();
            $until    = $sanction->getEffectiveTo() ?? $sanction->getEffectiveFrom();
            if ($task->getGroupTeacher() !== $from || ($pendingOn !== null && ($task->isCompleted() || ($until !== null && $until < $pendingOn)))) {
                continue;
            }
            $other = $sanction->getTasks()->findFirst(static fn (int $i, SanctionTask $t): bool => $t->getGroupTeacher() === $to);
            if ($other === null) {
                $task->setGroupTeacher($to);
            } elseif ($task->isBlank()) {
                $sanction->getTasks()->removeElement($task);
            } elseif ($other->isBlank()) {
                // Ya: Doctrine borra después de actualizar, y las dos coincidirían un momento en la misma materia.
                $this->tasks->deleteNow($other);
                $sanction->getTasks()->removeElement($other);
                $task->setGroupTeacher($to);
            }
            // Si las dos tienen algo escrito, se queda cada una donde está.
        }
    }

    /** Si queda alguna tarea en esa materia (contando lo que se ha movido y no se ha guardado todavía). */
    public function hasTasks(GroupTeacher $assignment): bool
    {
        foreach ($this->tasks->findByGroupTeacher($assignment) as $task) {
            if ($task->getGroupTeacher() === $assignment && $task->getSanction()->getTasks()->contains($task)) {
                return true;
            }
        }

        return false;
    }
}
