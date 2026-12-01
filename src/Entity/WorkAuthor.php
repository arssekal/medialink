<?php

namespace App\Entity;

use App\Repository\WorkAuthorRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: WorkAuthorRepository::class)]
#[ORM\Table(name: 'work_author')]
#[ORM\Index(name: 'idx_work_author_work', columns: ['work_id'])]
#[ORM\Index(name: 'idx_work_author_contributor', columns: ['contributor_id'])]
#[ORM\UniqueConstraint(name: 'uniq_work_author_pair', columns: ['work_id', 'contributor_id'])]
#[UniqueEntity(fields: ['work', 'contributor'])]
class WorkAuthor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Work::class, inversedBy: 'authors')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Work $work;

    #[ORM\ManyToOne(targetEntity: Contributor::class, inversedBy: 'workAuthorCredits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Contributor $contributor;

    #[ORM\Column(name: 'display_order', type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $displayOrder = 0;

    public function __construct(Work $work, Contributor $contributor, int $displayOrder = 0)
    {
        $this->work = $work;
        $this->contributor = $contributor;
        $this->displayOrder = $displayOrder;
        $work->addAuthor($this);
        $contributor->addWorkAuthorCredit($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->work->getTitle(), $this->contributor->getDisplayName());
    }

    public function getWork(): Work
    {
        return $this->work;
    }

    public function setWork(Work $work): self
    {
        if ($this->work === $work) {
            return $this;
        }

        if (isset($this->work)) {
            $this->work->removeAuthor($this);
        }

        $this->work = $work;
        $work->addAuthor($this);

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
            $this->contributor->removeWorkAuthorCredit($this);
        }

        $this->contributor = $contributor;
        $contributor->addWorkAuthorCredit($this);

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
