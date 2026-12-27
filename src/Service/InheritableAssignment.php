<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Group;
use App\Entity\Teacher;
use App\Entity\TimeSlot;

/** Algo que tiene (o tuvo) un docente en el curso y que se hereda al sustituir, para enseñarlo en «Gestionar sustitución». */
final readonly class InheritableAssignment
{
    /**
     * @param string                  $kind    `profile`, `tutor`, `subject` o `guard`
     * @param Teacher|null            $from    por quién lo tiene, si es de otra sustitución
     * @param \DateTimeImmutable|null $lostOn  qué día dejó de tenerlo, si se sabe
     */
    public function __construct(
        public string $kind,
        public ?string $profile = null,
        public ?Group $group = null,
        public ?string $subject = null,
        public ?TimeSlot $slot = null,
        public ?Teacher $from = null,
        public ?\DateTimeImmutable $lostOn = null,
    ) {}
}
