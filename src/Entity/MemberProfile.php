<?php

namespace App\Entity;

use App\Repository\MemberProfileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MemberProfileRepository::class)]
#[ORM\Table(name: 'member_profile')]
#[ORM\Index(name: 'idx_member_profile_plan', columns: ['subscription_plan_id'])]
#[UniqueEntity(fields: ['account'])]
#[UniqueEntity(fields: ['memberNumber'])]
class MemberProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Account::class, inversedBy: 'memberProfile')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Account $account;

    #[ORM\ManyToOne(targetEntity: SubscriptionPlan::class, inversedBy: 'memberProfiles')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private SubscriptionPlan $subscriptionPlan;

    #[ORM\Column(name: 'member_number', length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private string $memberNumber;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'memberProfile')]
    private Collection $loans;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'memberProfile')]
    private Collection $reservations;

    public function __construct(Account $account, SubscriptionPlan $subscriptionPlan, string $memberNumber)
    {
        $this->account = $account;
        $this->subscriptionPlan = $subscriptionPlan;
        $this->memberNumber = trim($memberNumber);
        $this->loans = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $account->setMemberProfile($this);
        $subscriptionPlan->addMemberProfile($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->memberNumber, $this->account->getEmail());
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function setAccount(Account $account): self
    {
        if ($this->account === $account) {
            return $this;
        }

        if (isset($this->account) && $this->account->getMemberProfile() === $this) {
            $this->account->setMemberProfile(null);
        }

        $this->account = $account;

        if ($account->getMemberProfile() !== $this) {
            $account->setMemberProfile($this);
        }

        return $this;
    }

    public function getSubscriptionPlan(): SubscriptionPlan
    {
        return $this->subscriptionPlan;
    }

    public function setSubscriptionPlan(SubscriptionPlan $subscriptionPlan): self
    {
        if ($this->subscriptionPlan === $subscriptionPlan) {
            return $this;
        }

        if (isset($this->subscriptionPlan)) {
            $this->subscriptionPlan->removeMemberProfile($this);
        }

        $this->subscriptionPlan = $subscriptionPlan;
        $subscriptionPlan->addMemberProfile($this);

        return $this;
    }

    public function getMemberNumber(): string
    {
        return $this->memberNumber;
    }

    public function setMemberNumber(string $memberNumber): self
    {
        $this->memberNumber = trim($memberNumber);

        return $this;
    }

    /** @return Collection<int, Loan> */
    public function getLoans(): Collection
    {
        return $this->loans;
    }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addLoan(Loan $loan): self
    {
        if (!$this->loans->contains($loan)) {
            $this->loans->add($loan);
        }

        return $this;
    }

    public function addReservation(Reservation $reservation): self
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
        }

        return $this;
    }
}
