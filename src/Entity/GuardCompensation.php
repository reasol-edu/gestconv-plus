<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GuardCompensationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * Minutos que la dirección suma a un docente en un tramo sin que los haya hecho, para que al volver de una ausencia corta no le toquen
 * todos los turnos hasta alcanzar a sus compañeros. Solo cuentan para ordenar el reparto ({@see \App\Service\GuardAccumulation}), nunca
 * en el informe de guardias. No se borran: se anulan.
 */
#[ORM\Entity(repositoryClass: GuardCompensationRepository::class)]
#[ORM\Index(name: 'idx_guard_compensation_slot', columns: ['time_slot_id'])]
#[ORM\Index(name: 'idx_guard_compensation_teacher', columns: ['teacher_id'])]
class GuardCompensation
{
    /** La clave de las aulas a cubrir en {@see $minutes}; la de cada puesto rotatorio es su id. */
    public const string CLASSES = 'class';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TimeSlot $timeSlot;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $teacher;

    /** Desde qué día cuenta. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    /** @var array<string, int> minutos por categoría ({@see CLASSES} o el id del puesto), solo las que suman */
    #[ORM\Column(type: Types::JSON)]
    private array $minutes;

    /** Puede contar cosas personales del docente: solo lo lee la dirección. */
    #[ORM\Column(type: Types::TEXT)]
    private string $reason;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $createdBy;

    #[ORM\Column(length: 255)]
    private string $createdByName;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** @param array<string, int> $minutes */
    public function __construct(TimeSlot $timeSlot, Teacher $teacher, \DateTimeImmutable $date, array $minutes, string $reason, Teacher $createdBy)
    {
        $this->timeSlot      = $timeSlot;
        $this->teacher       = $teacher;
        $this->date          = $date->setTime(0, 0);
        $this->minutes       = $minutes;
        $this->reason        = $reason;
        $this->createdBy     = $createdBy;
        $this->createdByName = $createdBy->getName()->full();
        $this->createdAt     = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTimeSlot(): TimeSlot
    {
        return $this->timeSlot;
    }

    public function getTeacher(): Teacher
    {
        return $this->teacher;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    /** @return array<string, int> */
    public function getMinutes(): array
    {
        return $this->minutes;
    }

    /** Los minutos que suma en una categoría: las aulas (`$post` null) o un puesto. */
    public function minutesFor(?GuardPost $post): int
    {
        return $this->minutes[self::keyOf($post)] ?? 0;
    }

    public static function keyOf(?GuardPost $post): string
    {
        return $post?->getId()->toRfc4122() ?? self::CLASSES;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getCreatedBy(): ?Teacher
    {
        return $this->createdBy;
    }

    public function getCreatedByName(): string
    {
        return $this->createdByName;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isCancelled(): bool
    {
        return $this->cancelledAt !== null;
    }

    public function cancel(): static
    {
        $this->cancelledAt = now();

        return $this;
    }
}
