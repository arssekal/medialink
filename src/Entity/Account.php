<?php

namespace App\Entity;

use App\Repository\AccountRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[ORM\Table(name: 'account')]
#[ORM\Index(name: 'idx_account_active', columns: ['is_active'])]
#[UniqueEntity(fields: ['email'])]
#[Assert\Callback('validateMemberProfile')]
class Account implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email;

    #[ORM\Column(name: 'password_hash', length: 255)]
    #[Assert\NotBlank]
    private string $passwordHash;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Choice(choices: ['ROLE_MEMBER', 'ROLE_LIBRARIAN', 'ROLE_ADMIN'])])]
    private array $roles = ['ROLE_MEMBER'];

    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $isActive = true;

    #[ORM\OneToOne(targetEntity: MemberProfile::class, mappedBy: 'account')]
    private ?MemberProfile $memberProfile = null;

    public function __construct(string $email, string $passwordHash = '')
    {
        $this->setEmail($email);
        $this->passwordHash = $passwordHash;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->email;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $passwordHash): self
    {
        $this->passwordHash = $passwordHash;

        return $this;
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): self
    {
        $this->roles = array_values(array_unique($roles));

        return $this;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getMemberProfile(): ?MemberProfile
    {
        return $this->memberProfile;
    }

    public function setMemberProfile(?MemberProfile $memberProfile): self
    {
        if ($this->memberProfile === $memberProfile) {
            return $this;
        }

        $this->memberProfile = $memberProfile;

        if ($memberProfile !== null && $memberProfile->getAccount() !== $this) {
            $memberProfile->setAccount($this);
        }

        return $this;
    }

    public function validateMemberProfile(ExecutionContextInterface $context): void
    {
        if (in_array('ROLE_MEMBER', $this->roles, true) && $this->memberProfile === null) {
            $context->buildViolation('Member accounts must have a member profile.')
                ->atPath('memberProfile')
                ->addViolation();
        }
    }
}
