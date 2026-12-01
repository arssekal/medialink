<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StatisticsDashboardTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        while ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testStatisticsDashboardRequiresStaffAuthorization(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');

        $member = new Account('stats-member-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $this->entityManager->persist($member);
        $this->entityManager->flush();
        $this->client->loginUser($member);
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testStaffLandsOnStatisticsDashboardAndCanFilterIt(): void
    {
        $staff = new Account('stats-staff-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $staff->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($staff);
        $this->entityManager->flush();
        $this->client->loginUser($staff);

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Tableau de bord statistique', $crawler->html());
        self::assertStringContainsString('Exemplaires au catalogue', $crawler->html());
        self::assertStringContainsString('Prêts sur la période', $crawler->html());
        self::assertStringContainsString('Documents jamais empruntés', $crawler->html());
        self::assertStringContainsString('monthly-loans-chart', $crawler->html());

        $crawler = $this->client->request('GET', '/admin', [
            'start' => 'not-a-date',
            'end' => '2026-12-01',
            'branch' => '99999999',
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Un ou plusieurs filtres étaient invalides', $crawler->html());

        $admin = new Account('stats-admin-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $admin->setRoles(['ROLE_ADMIN']);
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }
}
