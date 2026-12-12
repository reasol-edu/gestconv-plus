<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GuardCoverageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * Algo que cubrir en un tramo de guardia de un día concreto: la clase de un grupo (por la ausencia de un docente, con o sin
 * actividad dejada, o sobrevenida) o un puesto rotatorio (Biblioteca, Aula de convivencia…). Quienes lo cubren y cuánto tiempo
 * son sus {@see GuardShift}. Se crea al hacer la primera asignación (o al dar de alta una clase sobrevenida).
 *
 * El nombre del docente ausente y de los grupos se guardan también como texto: si la ausencia o la actividad se borran, el
 * historial y los informes siguen diciendo de qué clase se trataba.
 */
#[ORM\Entity(repositoryClass: GuardCoverageRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_guard_coverage_post', columns: ['time_slot_id', 'date', 'guard_post_id'])]
#[ORM\UniqueConstraint(name: 'uniq_guard_coverage_activity', columns: ['activity_id'])]
#[ORM\Index(name: 'idx_guard_coverage_slot_date', columns: ['time_slot_id', 'date'])]
class GuardCoverage
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TimeSlot $timeSlot;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    #[ORM\Column(length: 8, enumType: GuardCoverageKind::class)]
    private GuardCoverageKind $kind;

    /** Solo en los puestos rotatorios; no se puede borrar un puesto que tenga guardias registradas. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?GuardPost $guardPost = null;

    /** La actividad que dejó el docente ausente para este tramo, si la clase viene de una. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Activity $activity = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $absentTeacher = null;

    /** Nombre del docente ausente, tal como se vio al crear la cobertura. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $absentLabel = null;

    /** Grupos de la clase, como texto («2ºB, 2ºC»). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $groupsLabel = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $classroom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $createdBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, GuardShift> */
    #[ORM\OneToMany(targetEntity: GuardShift::class, mappedBy: 'coverage', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $shifts;

    public function __construct(TimeSlot $timeSlot, \DateTimeImmutable $date, GuardCoverageKind $kind)
    {
        $this->timeSlot  = $timeSlot;
        $this->date      = $date->setTime(0, 0);
        $this->kind      = $kind;
        $this->createdAt = now();
        $this->shifts    = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTimeSlot(): TimeSlot
    {
        return $this->timeSlot;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getKind(): GuardCoverageKind
    {
        return $this->kind;
    }

    public function isPost(): bool
    {
        return $this->kind === GuardCoverageKind::Post;
    }

    public function getGuardPost(): ?GuardPost
    {
        return $this->guardPost;
    }

    public function setGuardPost(?GuardPost $guardPost): static
    {
        $this->guardPost = $guardPost;

        return $this;
    }

    public function getActivity(): ?Activity
    {
        return $this->activity;
    }

    public function setActivity(?Activity $activity): static
    {
        $this->activity = $activity;

        return $this;
    }

    public function getAbsentTeacher(): ?Teacher
    {
        return $this->absentTeacher;
    }

    public function setAbsentTeacher(?Teacher $absentTeacher): static
    {
        $this->absentTeacher = $absentTeacher;
        $this->absentLabel   = $absentTeacher?->getName()->full();

        return $this;
    }

    public function getAbsentLabel(): ?string
    {
        return $this->absentLabel;
    }

    public function getGroupsLabel(): ?string
    {
        return $this->groupsLabel;
    }

    public function setGroupsLabel(?string $groupsLabel): static
    {
        $this->groupsLabel = $groupsLabel === null || trim($groupsLabel) === '' ? null : trim($groupsLabel);

        return $this;
    }

    public function getClassroom(): ?string
    {
        return $this->classroom;
    }

    public function setClassroom(?string $classroom): static
    {
        $this->classroom = $classroom === null || trim($classroom) === '' ? null : trim($classroom);

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note === null || trim($note) === '' ? null : trim($note);

        return $this;
    }

    public function getCreatedBy(): ?Teacher
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?Teacher $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, GuardShift> */
    public function getShifts(): Collection
    {
        return $this->shifts;
    }

    public function addShift(GuardShift $shift): static
    {
        if (!$this->shifts->contains($shift)) {
            $this->shifts->add($shift);
        }

        return $this;
    }

    public function removeShift(GuardShift $shift): static
    {
        $this->shifts->removeElement($shift);

        return $this;
    }

    /** Minutos cubiertos en total por todas las personas del puesto. */
    public function totalMinutes(): int
    {
        $total = 0;
        foreach ($this->shifts as $shift) {
            $total += $shift->getMinutes();
        }

        return $total;
    }
}
