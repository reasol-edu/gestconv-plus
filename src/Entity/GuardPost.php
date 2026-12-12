<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Catalog\CatalogEntryInterface;
use App\Repository\GuardPostRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Un puesto rotatorio de las guardias del centro (Aula de convivencia, Biblioteca, Patio…), distinto de las aulas que hay
 * que cubrir por la ausencia de un docente. Cada tramo horario habilita los que le correspondan ({@see TimeSlot::getGuardPosts()}).
 */
#[ORM\Entity(repositoryClass: GuardPostRepository::class)]
class GuardPost implements CatalogEntryInterface
{
    /** Personas que necesita cubrir un puesto a la vez, como máximo (límite del formulario). */
    public const int MAX_PEOPLE = 20;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private EducationalCentre $educationalCentre;

    #[ORM\Column(length: 200)]
    private string $name;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** Cuántas personas necesita el puesto en cada tramo en que está habilitado (0 = no avisa si está sin cubrir). */
    #[ORM\Column(options: ['default' => 1])]
    private int $peopleNeeded = 1;

    /** Si el puesto puede recibir alumnado expulsado de clase (aula de convivencia, aula de reflexión…): destino de partes y sanciones. */
    #[ORM\Column(options: ['default' => false])]
    private bool $acceptsReferrals = false;

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEducationalCentre(): EducationalCentre
    {
        return $this->educationalCentre;
    }

    public function setEducationalCentre(EducationalCentre $educationalCentre): static
    {
        $this->educationalCentre = $educationalCentre;

        return $this;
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getPeopleNeeded(): int
    {
        return $this->peopleNeeded;
    }

    public function setPeopleNeeded(int $peopleNeeded): static
    {
        $this->peopleNeeded = max(0, min(self::MAX_PEOPLE, $peopleNeeded));

        return $this;
    }

    public function acceptsReferrals(): bool
    {
        return $this->acceptsReferrals;
    }

    public function setAcceptsReferrals(bool $acceptsReferrals): static
    {
        $this->acceptsReferrals = $acceptsReferrals;

        return $this;
    }
}
