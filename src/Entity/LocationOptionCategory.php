<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Catalog\CatalogCategoryInterface;
use App\Repository\LocationOptionCategoryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: LocationOptionCategoryRepository::class)]
class LocationOptionCategory implements CatalogCategoryInterface
{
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

    /** Dónde se ofrecen sus ubicaciones: solo en los partes o en todos los sitios. */
    #[ORM\Column(length: 10, enumType: LocationScope::class, options: ['default' => 'all'])]
    private LocationScope $scope = LocationScope::All;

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

    public function getScope(): LocationScope
    {
        return $this->scope;
    }

    public function setScope(LocationScope $scope): static
    {
        $this->scope = $scope;

        return $this;
    }

    /** Sus ubicaciones se ofrecen también fuera de los partes (incidencias y actividades). */
    public function isForAllPlaces(): bool
    {
        return $this->scope === LocationScope::All;
    }
}
