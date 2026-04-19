<?php

namespace App\Entity;

use App\Repository\LanguageContributionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LanguageContributionRepository::class)]
class LanguageContribution extends AbstractContribution
{
    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Language::class)]
    private ?Language $approvedLanguage = null;

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getApprovedLanguage(): ?Language
    {
        return $this->approvedLanguage;
    }

    public function setApprovedLanguage(?Language $approvedLanguage): static
    {
        $this->approvedLanguage = $approvedLanguage;
        return $this;
    }
}
