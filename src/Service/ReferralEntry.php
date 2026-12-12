<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\IncidentReport;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\Teacher;

/**
 * Un alumno en la lista de un destino de expulsión un día: o se le espera (`visit` es null: viene de un parte o una sanción y nadie
 * ha anotado todavía su llegada) o ya tiene su visita anotada (presente, ha salido o no se presentó, o se añadió sin que se le esperase).
 */
final readonly class ReferralEntry
{
    public function __construct(
        public GuardPost $post,
        public \DateTimeImmutable $date,
        public Student $student,
        public Group $group,
        public ?IncidentReport $report,
        public ?Sanction $sanction,
        public ?StudentReferral $visit,
    ) {}

    public function isExpected(): bool
    {
        return $this->visit === null;
    }

    /** El estado anotado, o null mientras solo se le espera. */
    public function status(): ?ReferralStatus
    {
        return $this->visit?->getStatus();
    }

    /** Quién lo envió: quien registró el parte o la sanción (o, si se añadió sin origen, quien lo anotó). */
    public function sender(): ?Teacher
    {
        return $this->report?->getRegisteredBy() ?? $this->sanction?->getRegisteredBy() ?? $this->visit?->getCreatedBy();
    }

    /** La hora en que se le expulsó de clase, si viene de un parte. */
    public function expelledAt(): ?\DateTimeImmutable
    {
        return $this->report?->getOccurredAt();
    }

    /** Las tareas que dejó el docente al expulsarle, si viene de un parte. */
    public function assignedTasks(): ?string
    {
        return $this->report?->getAssignedTasks();
    }
}
