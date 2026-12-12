<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Catalog\CatalogEntryInterface;
use App\Repository\SanctionMeasureRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: SanctionMeasureRepository::class)]
class SanctionMeasure implements CatalogEntryInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private EducationalCentre $educationalCentre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SanctionMeasureCategory $category;

    #[ORM\Column(length: 500)]
    private string $name;

    #[ORM\Column(options: ['default' => false])]
    private bool $hasDateRange = false;

    /** Solo en las medidas con fechas: el destino en que se espera al alumno sancionado durante ese rango de días. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?GuardPost $referralPost = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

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

    public function getCategory(): SanctionMeasureCategory
    {
        return $this->category;
    }

    public function setCategory(SanctionMeasureCategory $category): static
    {
        $this->category = $category;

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

    public function hasDateRange(): bool
    {
        return $this->hasDateRange;
    }

    public function setHasDateRange(bool $hasDateRange): static
    {
        $this->hasDateRange = $hasDateRange;
        if (!$hasDateRange) {
            $this->referralPost = null;
        }

        return $this;
    }

    public function getReferralPost(): ?GuardPost
    {
        return $this->referralPost;
    }

    /** Solo tiene sentido en una medida con fechas (se espera al alumno durante un rango de días): en otro caso se ignora. */
    public function setReferralPost(?GuardPost $referralPost): static
    {
        $this->referralPost = $this->hasDateRange ? $referralPost : null;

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
}
