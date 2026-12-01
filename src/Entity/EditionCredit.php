<?php

namespace App\Entity;

use App\Enum\EditionCreditRole;
use App\Repository\EditionCreditRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionCreditRepository::class)]
#[ORM\Table(name: 'edition_credit')]
#[ORM\Index(name: 'idx_edition_credit_edition', columns: ['edition_id'])]
#[ORM\Index(name: 'idx_edition_credit_contributor', columns: ['contributor_id'])]
#[ORM\UniqueConstraint(name: 'uniq_edition_credit_role', columns: ['edition_id', 'contributor_id', 'role'])]
#[UniqueEntity(fields: ['edition', 'contributor', 'role'])]
class EditionCredit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'credits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Edition $edition;

    #[ORM\ManyToOne(targetEntity: Contributor::class, inversedBy: 'editionCredits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Contributor $contributor;

    #[ORM\Column(enumType: EditionCreditRole::class, length: 12)]
    private EditionCreditRole $role;

    #[ORM\Column(name: 'display_order', type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $displayOrder = 0;

    public function __construct(
        Edition $edition,
        Contributor $contributor,
        EditionCreditRole $role,
        int $displayOrder = 0,
    ) {
        $this->edition = $edition;
        $this->contributor = $contributor;
        $this->role = $role;
        $this->displayOrder = $displayOrder;
        $edition->addCredit($this);
        $contributor->addEditionCredit($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->edition, $this->contributor->getDisplayName());
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function setEdition(Edition $edition): self
    {
        if ($this->edition === $edition) {
            return $this;
        }

        if (isset($this->edition)) {
            $this->edition->removeCredit($this);
        }

        $this->edition = $edition;
        $edition->addCredit($this);

        return $this;
    }

    public function getContributor(): Contributor
    {
        return $this->contributor;
    }

    public function setContributor(Contributor $contributor): self
    {
        if ($this->contributor === $contributor) {
            return $this;
        }

        if (isset($this->contributor)) {
            $this->contributor->removeEditionCredit($this);
        }

        $this->contributor = $contributor;
        $contributor->addEditionCredit($this);

        return $this;
    }

    public function getRole(): EditionCreditRole
    {
        return $this->role;
    }

    public function setRole(EditionCreditRole $role): self
    {
        $this->role = $role;

        return $this;
    }

    public function getDisplayOrder(): int
    {
        return $this->displayOrder;
    }

    public function setDisplayOrder(int $displayOrder): self
    {
        $this->displayOrder = $displayOrder;

        return $this;
    }
}
