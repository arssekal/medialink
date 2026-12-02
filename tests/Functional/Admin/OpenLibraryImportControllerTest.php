<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OpenLibraryImportControllerTest extends WebTestCase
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

    public function testImportPageRequiresLibrarianRole(): void
    {
        $this->client->request('GET', '/admin/open-library/import');
        self::assertResponseRedirects('/login');

        $member = new Account('open-library-member-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $this->entityManager->persist($member);
        $this->entityManager->flush();
        $this->client->loginUser($member);
        $this->client->request('GET', '/admin/open-library/import');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanOpenImportAndInvalidCsrfIsRejected(): void
    {
        $librarian = new Account('open-library-staff-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $librarian->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($librarian);
        $this->entityManager->flush();
        $this->client->loginUser($librarian);

        $crawler = $this->client->request('GET', '/admin/open-library/import');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Rechercher et comparer', $crawler->html());

        $this->client->request('POST', '/admin/open-library/import', [
            'mode' => 'preview',
            'isbns' => '9780306406157',
            '_token' => 'invalid',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Le formulaire a expiré', $this->client->getResponse()->getContent());
    }

    public function testPreviewRejectsBatchesOverConfiguredLimit(): void
    {
        $librarian = new Account('open-library-librarian-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $librarian->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($librarian);
        $this->entityManager->flush();
        $this->client->loginUser($librarian);

        $crawler = $this->client->request('GET', '/admin/open-library/import');
        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/admin/open-library/import', [
            'mode' => 'preview',
            'isbns' => implode("\n", array_fill(0, 51, '9780306406157')),
            '_token' => $token,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('ne peut pas dépasser 50 ISBN', $this->client->getResponse()->getContent());
    }

    public function testPreviewRejectsOversizedInputBeforeParsing(): void
    {
        $librarian = new Account('open-library-limit-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $librarian->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($librarian);
        $this->entityManager->flush();
        $this->client->loginUser($librarian);

        $crawler = $this->client->request('GET', '/admin/open-library/import');
        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/admin/open-library/import', [
            'mode' => 'preview',
            'isbns' => str_repeat('x', 4001),
            '_token' => $token,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Limite : 4 000 caractères', $this->client->getResponse()->getContent());
    }
}
