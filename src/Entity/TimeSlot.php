<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TimeSlotRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TimeSlotRepository::class)]
class TimeSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    private string $name;

    /** 0 = lunes, 1 = martes, ... 6 = domingo. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $dayOfWeek;

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    private \DateTimeImmutable $startTime;

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    private \DateTimeImmutable $endTime;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private AcademicYear $academicYear;

    /** @var Collection<int, Teacher> */
    #[ORM\ManyToMany(targetEntity: Teacher::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'time_slot_teacher')]
    private Collection $guards;

    /**
     * Los puestos rotatorios de guardia habilitados en este tramo.
     *
     * @var Collection<int, GuardPost>
     */
    #[ORM\ManyToMany(targetEntity: GuardPost::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'time_slot_guard_post')]
    private Collection $guardPosts;

    public function __construct()
    {
        $this->guards     = new ArrayCollection();
        $this->guardPosts = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDayOfWeek(): int
    {
        return $this->dayOfWeek;
    }

    public function setDayOfWeek(int $dayOfWeek): static
    {
        $this->dayOfWeek = $dayOfWeek;

        return $this;
    }

    public function getStartTime(): \DateTimeImmutable
    {
        return $this->startTime;
    }

    public function setStartTime(\DateTimeImmutable $startTime): static
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): \DateTimeImmutable
    {
        return $this->endTime;
    }

    public function setEndTime(\DateTimeImmutable $endTime): static
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getAcademicYear(): AcademicYear
    {
        return $this->academicYear;
    }

    public function setAcademicYear(AcademicYear $academicYear): static
    {
        $this->academicYear = $academicYear;

        return $this;
    }

    /**
     * @return Collection<int, Teacher>
     */
    public function getGuards(): Collection
    {
        return $this->guards;
    }

    public function addGuard(Teacher $teacher): static
    {
        if (!$this->guards->contains($teacher)) {
            $this->guards->add($teacher);
        }

        return $this;
    }

    public function removeGuard(Teacher $teacher): static
    {
        $this->guards->removeElement($teacher);

        return $this;
    }

    /**
     * @return Collection<int, GuardPost>
     */
    public function getGuardPosts(): Collection
    {
        return $this->guardPosts;
    }

    public function hasGuardPost(GuardPost $post): bool
    {
        return $this->guardPosts->contains($post);
    }

    public function addGuardPost(GuardPost $post): static
    {
        if (!$this->guardPosts->contains($post)) {
            $this->guardPosts->add($post);
        }

        return $this;
    }

    public function removeGuardPost(GuardPost $post): static
    {
        $this->guardPosts->removeElement($post);

        return $this;
    }
}
