<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TeacherSubstitutionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * Un docente sustituye a otro en un curso, desde un día y hasta que se da por terminada. Guarda qué se le añadió al sustituto/a para
 * poder quitárselo al terminar, y de ella sale también a quién se le cuentan los minutos de guardia mientras dura y después
 * ({@see \App\Service\GuardAccumulation}): las guardias hechas no se reescriben nunca.
 */
#[ORM\Entity(repositoryClass: TeacherSubstitutionRepository::class)]
#[ORM\Index(name: 'idx_teacher_substitution_year', columns: ['academic_year_id'])]
#[ORM\Index(name: 'idx_teacher_substitution_replaced', columns: ['replaced_id'])]
#[ORM\Index(name: 'idx_teacher_substitution_substitute', columns: ['substitute_id'])]
class TeacherSubstitution
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AcademicYear $academicYear;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $replaced;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $substitute;

    /** Primer día en que el sustituto/a hace las guardias del sustituido. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startsOn;

    /** Día en que se dio por terminada (null: sigue en curso). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedOn = null;

    /**
     * Lo que se le añadió al sustituto/a, como claves de {@see \App\Service\TeacherReplacement} («guard:<tramo>», «tutor:<grupo>»…).
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $inherited = [];

    /**
     * De lo heredado, lo que el sustituto/a dejó de tener antes de terminar, y qué día. Al terminar ya no se le quita, pero hace falta
     * para saber de quién eran las guardias que hizo hasta entonces.
     *
     * @var array<string, string>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $lost = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $createdBy;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $endedBy = null;

    public function __construct(AcademicYear $academicYear, Teacher $replaced, Teacher $substitute, \DateTimeImmutable $startsOn, ?Teacher $createdBy = null)
    {
        $this->academicYear = $academicYear;
        $this->replaced     = $replaced;
        $this->substitute   = $substitute;
        $this->startsOn     = $startsOn->setTime(0, 0);
        $this->createdBy    = $createdBy;
        $this->createdAt    = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAcademicYear(): AcademicYear
    {
        return $this->academicYear;
    }

    public function getReplaced(): Teacher
    {
        return $this->replaced;
    }

    public function getSubstitute(): Teacher
    {
        return $this->substitute;
    }

    public function getStartsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function getEndedOn(): ?\DateTimeImmutable
    {
        return $this->endedOn;
    }

    public function isOpen(): bool
    {
        return $this->endedOn === null;
    }

    public function end(\DateTimeImmutable $day, ?Teacher $by = null): static
    {
        $this->endedOn = $day->setTime(0, 0);
        $this->endedBy = $by;

        return $this;
    }

    public function setStartsOn(\DateTimeImmutable $startsOn): static
    {
        $this->startsOn = $startsOn->setTime(0, 0);

        return $this;
    }

    /**
     * Lo que el sustituto/a tiene por esta sustitución y se le quitará al terminar.
     *
     * @return list<string>
     */
    public function getInherited(): array
    {
        return array_values(array_diff($this->inherited, array_keys($this->lost ?? [])));
    }

    /**
     * Lo heredado que el sustituto/a dejó de tener antes de terminar, y qué día (Y-m-d).
     *
     * @return array<string, string>
     */
    public function getLost(): array
    {
        return $this->lost ?? [];
    }

    /** Si en una fecha el sustituto/a tenía algo por esta sustitución (no mira cuándo empezó ni cuándo terminó). */
    public function hadInherited(string $key, \DateTimeImmutable $on): bool
    {
        $lostOn = $this->lost[$key] ?? null;

        return in_array($key, $this->inherited, true) && ($lostOn === null || $on->format('Y-m-d') <= $lostOn);
    }

    /** @param list<string> $keys */
    public function addInherited(array $keys): static
    {
        $this->inherited = array_values(array_unique([...$this->inherited, ...$keys]));
        $this->lost      = array_diff_key($this->lost ?? [], array_flip($keys)) ?: null;

        return $this;
    }

    /** @param list<string> $keys lo heredado que el sustituto/a deja de tener: si se le vuelve a dar, será suyo */
    public function markLost(array $keys, \DateTimeImmutable $day): static
    {
        $this->lost = [...($this->lost ?? []), ...array_fill_keys($keys, $day->format('Y-m-d'))] ?: null;

        return $this;
    }

    public function getCreatedBy(): ?Teacher
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEndedBy(): ?Teacher
    {
        return $this->endedBy;
    }
}
