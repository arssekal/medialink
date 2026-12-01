<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Account;
use App\Entity\Branch;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionCredit;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\Work;
use App\Entity\WorkAuthor;
use App\Enum\CopyCondition;
use App\Enum\EditionCreditRole;
use App\Enum\EditionFormat;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixtures extends Fixture
{
    private const SEED = 20261201;
    private const WORK_COUNT = 320;
    private const EDITION_COUNT = 360;
    private const COPY_COUNT = 600;
    private const MEMBER_COUNT = 1500;

    private const MEMBER_EMAIL = 'member@medialink.test';
    private const LIBRARIAN_EMAIL = 'librarian@medialink.test';
    private const ADMIN_EMAIL = 'admin@medialink.test';
    private const MEMBER_PASSWORD = 'MediaLink-Membre-2026!';
    private const LIBRARIAN_PASSWORD = 'MediaLink-Biblio-2026!';
    private const ADMIN_PASSWORD = 'MediaLink-Admin-2026!';

    private Generator $faker;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(self::SEED);
    }

    public function load(ObjectManager $manager): void
    {
        $branches = [
            new Branch('RABAT-CENTRE', 'Médiathèque Rabat-Centre', '12 avenue Mohammed V, Rabat'),
            new Branch('RABAT-AGDAL', 'Médiathèque Rabat-Agdal', '8 rue Oqba, Agdal, Rabat'),
        ];
        foreach ($branches as $branch) {
            $manager->persist($branch);
        }

        $plans = [
            new SubscriptionPlan('ESSENTIEL', 'Essentiel', 3, 14),
            new SubscriptionPlan('CONFORT', 'Confort', 5, 21),
            new SubscriptionPlan('FAMILLE', 'Famille', 8, 28),
        ];
        foreach ($plans as $plan) {
            $manager->persist($plan);
        }

        $contributors = [];
        for ($index = 0; $index < 100; ++$index) {
            $contributor = new Contributor($this->faker->name());
            $contributors[] = $contributor;
            $manager->persist($contributor);
        }

        [, $editions] = $this->createCatalogue($manager, $contributors);
        $copies = $this->createCopies($manager, $editions, $branches);
        $members = $this->createMembers($manager, $plans);
        $this->createStaffAccounts($manager);
        $manager->flush();

        foreach (array_slice($copies, 20, 20) as $copy) {
            $copy->markDamaged();
        }

        $referenceDate = new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('Africa/Casablanca'));
        $this->createLoans($manager, $copies, $members, $referenceDate);
        $manager->flush();

        $this->createReservationsAndTransfers($manager, $copies, $editions, $members, $branches);
        $manager->flush();
    }

    /**
     * @param list<Contributor> $contributors
     *
     * @return array{list<Work>, list<Edition>}
     */
    private function createCatalogue(ObjectManager $manager, array $contributors): array
    {
        $works = [];
        $editions = [];
        $formats = EditionFormat::cases();
        $isbnSequence = 1;

        for ($index = 0; $index < self::WORK_COUNT; ++$index) {
            $work = new Work(
                sprintf('%s (%03d)', $this->faker->sentence(3), $index + 1),
                $this->faker->optional(0.75)->paragraph(),
            );
            $works[] = $work;
            $manager->persist($work);

            $authorCount = $index % 5 === 0 ? 2 : 1;
            for ($authorOrder = 0; $authorOrder < $authorCount; ++$authorOrder) {
                $author = $contributors[($index + 17 * $authorOrder) % count($contributors)];
                $manager->persist(new WorkAuthor($work, $author, $authorOrder));
            }

            $editionFormats = [$formats[$index % count($formats)]];
            if ($index % 8 === 0) {
                $editionFormats[] = $formats[($index + 1) % count($formats)];
            }

            foreach ($editionFormats as $format) {
                $edition = new Edition($work, $format);
                $edition->setPublisher($this->faker->company());
                $edition->setPublicationYear($this->faker->numberBetween(1950, 2025));

                if ($format !== EditionFormat::DVD && count($editions) % 7 !== 0) {
                    $edition->setIsbn($this->makeIsbn13($isbnSequence++));
                }

                if (count($editions) % 4 === 0) {
                    $edition->setCoverUrl(sprintf('https://covers.medialink.test/edition-%04d.jpg', count($editions) + 1));
                }

                $editions[] = $edition;
                $manager->persist($edition);

                $editionIndex = count($editions) - 1;
                if ($editionIndex % 6 === 0) {
                    $manager->persist(new EditionCredit(
                        $edition,
                        $contributors[($editionIndex + 31) % count($contributors)],
                        EditionCreditRole::TRANSLATOR,
                    ));
                }
                if ($editionIndex % 9 === 0) {
                    $manager->persist(new EditionCredit(
                        $edition,
                        $contributors[($editionIndex + 47) % count($contributors)],
                        EditionCreditRole::ILLUSTRATOR,
                    ));
                }
            }
        }

        if (count($editions) !== self::EDITION_COUNT) {
            throw new \LogicException('The fixture edition count does not match its configured quantity.');
        }

        return [$works, $editions];
    }

    /**
     * @param list<Edition> $editions
     * @param list<Branch> $branches
     *
     * @return list<Copy>
     */
    private function createCopies(ObjectManager $manager, array $editions, array $branches): array
    {
        $copies = [];

        foreach ($editions as $index => $edition) {
            $copy = new Copy($edition, $branches[$index % count($branches)], sprintf('ML-%06d', count($copies) + 1));
            $copies[] = $copy;
            $manager->persist($copy);
        }

        for ($index = 0; count($copies) < self::COPY_COUNT; ++$index) {
            $edition = $editions[$index % 40];
            $copy = new Copy(
                $edition,
                $branches[($index + 1) % count($branches)],
                sprintf('ML-%06d', count($copies) + 1),
            );
            $copies[] = $copy;
            $manager->persist($copy);
        }

        return $copies;
    }

    /**
     * @param list<SubscriptionPlan> $plans
     *
     * @return list<MemberProfile>
     */
    private function createMembers(ObjectManager $manager, array $plans): array
    {
        $members = [];
        $samplePasswordHash = null;

        for ($index = 0; $index < self::MEMBER_COUNT; ++$index) {
            $number = $index + 1;
            $account = new Account($number === 1
                ? self::MEMBER_EMAIL
                : sprintf('member%04d.%s@medialink.test', $number, $this->faker->unique()->userName()));
            $account->setRoles(['ROLE_MEMBER']);

            if ($number === 1) {
                $account->setPasswordHash($this->passwordHasher->hashPassword($account, self::MEMBER_PASSWORD));
            } else {
                $samplePasswordHash ??= $this->passwordHasher->hashPassword($account, bin2hex(random_bytes(32)));
                $account->setPasswordHash($samplePasswordHash);
            }

            $member = new MemberProfile($account, $plans[$index % count($plans)], sprintf('ADH-%06d', $number));
            $members[] = $member;
            $manager->persist($account);
            $manager->persist($member);
        }

        return $members;
    }

    private function createStaffAccounts(ObjectManager $manager): void
    {
        foreach ([
            [self::LIBRARIAN_EMAIL, self::LIBRARIAN_PASSWORD, 'ROLE_LIBRARIAN'],
            [self::ADMIN_EMAIL, self::ADMIN_PASSWORD, 'ROLE_ADMIN'],
        ] as [$email, $password, $role]) {
            $account = new Account($email);
            $account->setRoles([$role]);
            $account->setPasswordHash($this->passwordHasher->hashPassword($account, $password));
            $manager->persist($account);
        }
    }

    /**
     * @param list<Copy> $copies
     * @param list<MemberProfile> $members
     */
    private function createLoans(
        ObjectManager $manager,
        array $copies,
        array $members,
        \DateTimeImmutable $referenceDate,
    ): void {
        for ($index = 0; $index < 160; ++$index) {
            $member = $members[$index];
            $duration = $member->getSubscriptionPlan()->getLoanDurationDays();
            $borrowedAt = $referenceDate->modify('-'.($duration - 3).' days')->setTime(9, 0);
            $this->createLoan($manager, $copies[70 + $index], $member, $borrowedAt, null);
        }

        for ($index = 0; $index < 60; ++$index) {
            $member = $members[160 + $index];
            $duration = $member->getSubscriptionPlan()->getLoanDurationDays();
            $daysLate = 3 + $index % 10;
            $dueAt = $referenceDate->modify("-{$daysLate} days")->setTime(18, 0);
            $borrowedAt = $dueAt->modify("-{$duration} days")->setTime(9, 0);
            $this->createLoan($manager, $copies[230 + $index], $member, $borrowedAt, null);
        }

        for ($index = 0; $index < 30; ++$index) {
            $member = $members[220 + $index];
            $duration = $member->getSubscriptionPlan()->getLoanDurationDays();
            $daysLate = 1 + $index % 8;
            $borrowedAt = $referenceDate->modify('-'.($duration + 30 + $daysLate).' days')->setTime(9, 0);
            $dueAt = $borrowedAt->modify("+{$duration} days")->setTime(18, 0);
            $lostAt = $dueAt->modify("+{$daysLate} days")->setTime(12, 0);
            $this->createLoan($manager, $copies[40 + $index], $member, $borrowedAt, $lostAt, true);
        }

        for ($index = 0; $index < 230; ++$index) {
            $member = $members[250 + $index];
            $duration = $member->getSubscriptionPlan()->getLoanDurationDays();
            $daysLate = $index % 4 === 0 ? 1 + $index % 10 : 0;
            $borrowedAt = $referenceDate->modify('-'.($duration + 45 + $index % 100).' days')->setTime(9, 0);
            $dueAt = $borrowedAt->modify("+{$duration} days")->setTime(18, 0);
            $returnedAt = $dueAt->modify("+{$daysLate} days")->setTime(19, 0);
            $this->createLoan($manager, $copies[290 + $index], $member, $borrowedAt, $returnedAt);
        }
    }

    private function createLoan(
        ObjectManager $manager,
        Copy $copy,
        MemberProfile $member,
        \DateTimeImmutable $borrowedAt,
        ?\DateTimeImmutable $closedAt,
        bool $lost = false,
    ): Loan {
        $dueAt = $borrowedAt->modify('+'.$member->getSubscriptionPlan()->getLoanDurationDays().' days')->setTime(18, 0);
        $loan = new Loan($copy, $member, $borrowedAt, $dueAt);
        $manager->persist($loan);

        if ($closedAt !== null) {
            if ($lost) {
                $copy->markLost($closedAt);
            } else {
                $loan->return($closedAt);
            }

            $daysLate = $this->calendarDaysLate($dueAt, $closedAt);
            if ($daysLate > 0) {
                $manager->persist(new Penalty($loan, number_format($daysLate * 2, 2, '.', ''), $closedAt));
            }
        }

        return $loan;
    }

    /**
     * @param list<Copy> $copies
     * @param list<Edition> $editions
     * @param list<MemberProfile> $members
     * @param list<Branch> $branches
     */
    private function createReservationsAndTransfers(
        ObjectManager $manager,
        array $copies,
        array $editions,
        array $members,
        array $branches,
    ): void {
        $queue = [];
        $reservedEdition = $editions[0];
        for ($index = 0; $index < 4; ++$index) {
            $reservation = new Reservation($reservedEdition, $members[900 + $index], $branches[0]);
            $queue[] = $reservation;
            $manager->persist($reservation);
        }

        for ($index = 0; $index < 40; ++$index) {
            $reservation = new Reservation(
                $editions[20 + $index],
                $members[1000 + $index],
                $branches[$index % count($branches)],
            );
            $manager->persist($reservation);
        }

        $manager->flush();

        usort($queue, static function (Reservation $left, Reservation $right): int {
            $createdAtOrder = $left->getCreatedAt() <=> $right->getCreatedAt();

            return $createdAtOrder !== 0
                ? $createdAtOrder
                : (($left->getId() ?? 0) <=> ($right->getId() ?? 0));
        });

        $localCopy = $this->findAvailableCopy($copies, $reservedEdition, $branches[0]);
        $transitCopy = $this->findAvailableCopy($copies, $reservedEdition, $branches[1], [$localCopy]);
        $arrivingCopy = $this->findAvailableCopy($copies, $reservedEdition, $branches[1], [$localCopy, $transitCopy]);
        $assignedAt = new \DateTimeImmutable();

        $queue[0]->assignToCopy($localCopy, $assignedAt);
        $queue[1]->assignToCopy($transitCopy, $assignedAt);
        $inTransit = new Transfer($transitCopy, $branches[1], $branches[0], $assignedAt);
        $manager->persist($inTransit);

        $queue[2]->assignToCopy($arrivingCopy, $assignedAt);
        $receivedTransfer = new Transfer($arrivingCopy, $branches[1], $branches[0], $assignedAt);
        $receivedAt = new \DateTimeImmutable();
        $receivedTransfer->receive($receivedAt);
        $queue[2]->markReadyForPickup($receivedAt);
        $manager->persist($receivedTransfer);
    }

    /**
     * @param list<Copy> $copies
     * @param list<Copy> $excluded
     */
    private function findAvailableCopy(
        array $copies,
        Edition $edition,
        Branch $branch,
        array $excluded = [],
    ): Copy {
        foreach ($copies as $copy) {
            if ($copy->getEdition() === $edition
                && $copy->getBranch() === $branch
                && !in_array($copy, $excluded, true)
                && $copy->getCondition() === CopyCondition::GOOD
                && $copy->isAvailable()) {
                return $copy;
            }
        }

        throw new \LogicException(sprintf(
            'No available copy found for edition %s at branch %s.',
            $edition->getWork()->getTitle(),
            $branch->getCode(),
        ));
    }

    private function calendarDaysLate(\DateTimeImmutable $dueAt, \DateTimeImmutable $closedAt): int
    {
        $dueDay = $dueAt->setTime(0, 0);
        $closedDay = $closedAt->setTime(0, 0);

        if ($closedDay <= $dueDay) {
            return 0;
        }

        return (int) $dueDay->diff($closedDay)->format('%a');
    }

    private function makeIsbn13(int $sequence): string
    {
        $firstTwelveDigits = sprintf('978%09d', $sequence);
        $sum = 0;
        for ($index = 0; $index < 12; ++$index) {
            $sum += (int) $firstTwelveDigits[$index] * ($index % 2 === 0 ? 1 : 3);
        }

        return $firstTwelveDigits.((10 - $sum % 10) % 10);
    }
}
