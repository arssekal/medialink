<?php

namespace App\Entity;

use App\Repository\SubscriptionPlanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SubscriptionPlanRepository::class)]
#[ORM\Table(name: 'subscription_plan')]
#[UniqueEntity(fields: ['code'])]
class SubscriptionPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private string $code;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\Column(type: 'integer')]
    #[Assert\Positive]
    private int $maxActiveLoans;

    #[ORM\Column(type: 'integer')]
    #[Assert\Positive]
    private int $loanDurationDays;

    /** @var Collection<int, MemberProfile> */
    #[ORM\OneToMany(targetEntity: MemberProfile::class, mappedBy: 'subscriptionPlan')]
    private Collection $memberProfiles;

    public function __construct(string $code, string $name, int $maxActiveLoans, int $loanDurationDays)
    {
        $this->code = trim($code);
        $this->name = trim($name);
        $this->maxActiveLoans = $maxActiveLoans;
        $this->loanDurationDays = $loanDurationDays;
        $this->memberProfiles = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = trim($code);

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = trim($name);

        return $this;
    }

    public function getMaxActiveLoans(): int
    {
        return $this->maxActiveLoans;
    }

    public function setMaxActiveLoans(int $maxActiveLoans): self
    {
        $this->maxActiveLoans = $maxActiveLoans;

        return $this;
    }

    public function getLoanDurationDays(): int
    {
        return $this->loanDurationDays;
    }

    public function setLoanDurationDays(int $loanDurationDays): self
    {
        $this->loanDurationDays = $loanDurationDays;

        return $this;
    }

    /** @return Collection<int, MemberProfile> */
    public function getMemberProfiles(): Collection
    {
        return $this->memberProfiles;
    }

    public function addMemberProfile(MemberProfile $profile): self
    {
        if (!$this->memberProfiles->contains($profile)) {
            $this->memberProfiles->add($profile);
        }

        return $this;
    }

    public function removeMemberProfile(MemberProfile $profile): self
    {
        $this->memberProfiles->removeElement($profile);

        return $this;
    }
}
