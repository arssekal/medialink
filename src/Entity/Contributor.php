<?php

namespace App\Entity;

use App\Repository\ContributorRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ContributorRepository::class)]
#[ORM\Table(name: 'contributor')]
#[ORM\Index(name: 'idx_contributor_display_name', columns: ['display_name'])]
class Contributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    private string $displayName;

    /** @var Collection<int, WorkAuthor> */
    #[ORM\OneToMany(targetEntity: WorkAuthor::class, mappedBy: 'contributor')]
    private Collection $workAuthorCredits;

    /** @var Collection<int, EditionCredit> */
    #[ORM\OneToMany(targetEntity: EditionCredit::class, mappedBy: 'contributor')]
    private Collection $editionCredits;

    public function __construct(string $displayName)
    {
        $this->displayName = trim($displayName);
        $this->workAuthorCredits = new ArrayCollection();
        $this->editionCredits = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->displayName;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): self
    {
        $this->displayName = trim($displayName);

        return $this;
    }

    /** @return Collection<int, WorkAuthor> */
    public function getWorkAuthorCredits(): Collection
    {
        return $this->workAuthorCredits;
    }

    public function addWorkAuthorCredit(WorkAuthor $credit): self
    {
        if (!$this->workAuthorCredits->contains($credit)) {
            $this->workAuthorCredits->add($credit);
        }

        return $this;
    }

    public function removeWorkAuthorCredit(WorkAuthor $credit): self
    {
        $this->workAuthorCredits->removeElement($credit);

        return $this;
    }

    /** @return Collection<int, EditionCredit> */
    public function getEditionCredits(): Collection
    {
        return $this->editionCredits;
    }

    public function addEditionCredit(EditionCredit $credit): self
    {
        if (!$this->editionCredits->contains($credit)) {
            $this->editionCredits->add($credit);
        }

        return $this;
    }

    public function removeEditionCredit(EditionCredit $credit): self
    {
        $this->editionCredits->removeElement($credit);

        return $this;
    }
}
