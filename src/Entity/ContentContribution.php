<?php

namespace App\Entity;

use App\Enum\ContentType;
use App\Repository\ContentContributionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ContentContributionRepository::class)]
class ContentContribution extends AbstractContribution
{
    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(enumType: ContentType::class)]
    private ?ContentType $type = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $codeExample = null;

    #[ORM\ManyToOne(targetEntity: Section::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Section $section = null;

    #[ORM\Column]
    private ?int $sortOrder = null;

    #[ORM\ManyToOne(targetEntity: Content::class)]
    private ?Content $approvedContent = null;

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getType(): ?ContentType
    {
        return $this->type;
    }

    public function setType(ContentType $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getCodeExample(): ?string
    {
        return $this->codeExample;
    }

    public function setCodeExample(?string $codeExample): static
    {
        $this->codeExample = $codeExample;
        return $this;
    }

    public function getSection(): ?Section
    {
        return $this->section;
    }

    public function setSection(?Section $section): static
    {
        $this->section = $section;
        return $this;
    }

    public function getSortOrder(): ?int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->sortOrder = $sortOrder;
        return $this;
    }

    public function getApprovedContent(): ?Content
    {
        return $this->approvedContent;
    }

    public function setApprovedContent(?Content $approvedContent): static
    {
        $this->approvedContent = $approvedContent;
        return $this;
    }
}
