<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GuardLogEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * El historial de un tramo de guardia en un día: quién anotó o cambió cada cosa. Es consultable por quienes tienen guardia en el
 * tramo (a diferencia del registro de actividad, que solo ve la administración). Los nombres y los datos se guardan como texto
 * para que el historial se pueda leer aunque luego se borren las personas o las clases.
 */
#[ORM\Entity(repositoryClass: GuardLogEntryRepository::class)]
#[ORM\Index(name: 'idx_guard_log_slot_date', columns: ['time_slot_id', 'date'])]
class GuardLogEntry
{
    public const string ASSIGNED         = 'assigned';
    public const string MINUTES_CHANGED  = 'minutes_changed';
    public const string REMOVED          = 'removed';
    public const string CLASS_ADDED      = 'class_added';
    public const string COVERAGE_REMOVED = 'coverage_removed';
    /** Lleva el motivo en `reason`, que solo puede leer la dirección. */
    public const string COMPENSATED            = 'compensated';
    public const string COMPENSATION_CANCELLED = 'compensation_cancelled';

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

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $actor;

    #[ORM\Column(length: 255)]
    private string $actorName;

    #[ORM\Column(length: 40)]
    private string $action;

    /** @var array<string, scalar|null> */
    #[ORM\Column(type: Types::JSON)]
    private array $data;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, scalar|null> $data */
    public function __construct(TimeSlot $timeSlot, \DateTimeImmutable $date, Teacher $actor, string $action, array $data = [])
    {
        $this->timeSlot  = $timeSlot;
        $this->date      = $date->setTime(0, 0);
        $this->actor     = $actor;
        $this->actorName = $actor->getName()->full();
        $this->action    = $action;
        $this->data      = $data;
        $this->createdAt = now();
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

    public function getActor(): ?Teacher
    {
        return $this->actor;
    }

    public function getActorName(): string
    {
        return $this->actorName;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    /** @return array<string, scalar|null> */
    public function getData(): array
    {
        return $this->data;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
