<?php

namespace App\Tests\Integration\Circulation;

use App\Entity\Account;
use App\Entity\Branch;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\MemberProfile;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Enum\EditionFormat;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class AbstractCirculationTestCase extends KernelTestCase
{
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    /**
     * @return array{
     *     token: string,
     *     branch: Branch,
     *     pickupBranch: Branch,
     *     edition: Edition,
     *     copies: list<Copy>,
     *     members: list<MemberProfile>
     * }
     */
    protected function createScenario(
        int $copyCount = 1,
        int $maxActiveLoans = 3,
        int $loanDurationDays = 14,
        int $memberCount = 3,
    ): array {
        $token = bin2hex(random_bytes(6));
        $branch = new Branch('SRC'.$token, 'Source '.$token, '1 Test Street');
        $pickupBranch = new Branch('DST'.$token, 'Destination '.$token, '2 Test Street');
        $work = new Work('Test work '.$token);
        $edition = new Edition($work, EditionFormat::BOOK);
        $plan = new SubscriptionPlan('PLAN'.$token, 'Test plan '.$token, $maxActiveLoans, $loanDurationDays);
        $copies = [];
        $members = [];

        for ($index = 0; $index < $copyCount; ++$index) {
            $copies[] = new Copy($edition, $branch, sprintf('INV-%s-%d', $token, $index));
        }

        for ($index = 0; $index < $memberCount; ++$index) {
            $account = new Account(sprintf('member-%s-%d@example.test', $token, $index), 'test-password-hash');
            $members[] = new MemberProfile($account, $plan, sprintf('MEM-%s-%d', $token, $index));
            $this->entityManager->persist($account);
        }

        $this->entityManager->persist($branch);
        $this->entityManager->persist($pickupBranch);
        $this->entityManager->persist($work);
        $this->entityManager->persist($edition);
        $this->entityManager->persist($plan);
        foreach ($copies as $copy) {
            $this->entityManager->persist($copy);
        }
        foreach ($members as $member) {
            $this->entityManager->persist($member);
        }
        $this->entityManager->flush();

        return [
            'token' => $token,
            'branch' => $branch,
            'pickupBranch' => $pickupBranch,
            'edition' => $edition,
            'copies' => $copies,
            'members' => $members,
        ];
    }
}
