<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GuardShiftRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * Los minutos que un docente está (o se prevé que esté) en una cobertura de guardia. Lo previsto y lo realizado van en el
 * mismo dato: se corrige cuando haga falta y cada cambio queda en el historial ({@see GuardLogEntry}).
 */
#[ORM\Entity(repositoryClass: GuardShiftRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_guard_shift_coverage_teacher', columns: ['coverage_id', 'teacher_id'])]
#[ORM\Index(name: 'idx_guard_shift_teacher', columns: ['teacher_id'])]
class GuardShift
{
    /** Los minutos se anotan de 5 en 5. */
    public const int STEP = 5;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'shifts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private GuardCoverage $coverage;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $teacher;

    #[ORM\Column]
    private int $minutes;

    /** Si el docente no figuraba de guardia en el tramo y la dirección lo añadió ese día como refuerzo. */
    #[ORM\Column(options: ['default' => false])]
    private bool $reinforcement = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $assignedBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $updatedBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(GuardCoverage $coverage, Teacher $teacher, int $minutes, ?Teacher $assignedBy = null)
    {
        $this->coverage   = $coverage;
        $this->teacher    = $teacher;
        $this->minutes    = $minutes;
        $this->assignedBy = $assignedBy;
        $this->createdAt  = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCoverage(): GuardCoverage
    {
        return $this->coverage;
    }

    public function getTeacher(): Teacher
    {
        return $this->teacher;
    }

    public function getMinutes(): int
    {
        return $this->minutes;
    }

    public function setMinutes(int $minutes, Teacher $by): static
    {
        $this->minutes   = $minutes;
        $this->updatedBy = $by;
        $this->updatedAt = now();

        return $this;
    }

    public function isReinforcement(): bool
    {
        return $this->reinforcement;
    }

    public function setReinforcement(bool $reinforcement): static
    {
        $this->reinforcement = $reinforcement;

        return $this;
    }

    public function getAssignedBy(): ?Teacher
    {
        return $this->assignedBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedBy(): ?Teacher
    {
        return $this->updatedBy;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
