<?php

namespace App\Tests\Functional;

use App\Entity\Branch;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Entity\WorkAuthor;
use App\Enum\EditionFormat;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CatalogueControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;
    private Work $work;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        $token = bin2hex(random_bytes(6));
        $this->branch = new Branch('CAT'.$token, 'Catalogue '.$token, '1 Test Street');
        $this->work = new Work('Searchable work '.$token, 'A catalogue test description.');
        $edition = new Edition($this->work, EditionFormat::BOOK);
        $edition->setIsbn('978-1-4028-9462-6');
        $contributor = new Contributor('Auteur Recherche '.$token);
        $workAuthor = new WorkAuthor($this->work, $contributor);
        $copy = new Copy($edition, $this->branch, 'CAT-INV-'.$token);
        $plan = new SubscriptionPlan('CATPLAN'.$token, 'Catalogue test plan', 2, 14);

        foreach ([$this->branch, $this->work, $edition, $contributor, $workAuthor, $copy, $plan] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        while ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testCatalogueSearchFindsTitlesAuthorsAndIsbns(): void
    {
        foreach (['Searchable work', 'Auteur Recherche', '9781402894626'] as $term) {
            $crawler = $this->client->request('GET', '/catalogue', ['q' => $term]);

            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Searchable work', $crawler->html());
        }
    }

    public function testCatalogueFiltersByFormatBranchAndAvailability(): void
    {
        $crawler = $this->client->request('GET', '/catalogue', [
            'format' => EditionFormat::BOOK->value,
            'branch' => (string) $this->branch->getId(),
            'availability' => 'available',
        ]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Searchable work', $crawler->html());

        $this->client->request('GET', '/catalogue', [
            'branch' => (string) $this->branch->getId(),
            'availability' => 'unavailable',
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Searchable work', $this->client->getResponse()->getContent());
    }

    public function testWorkDetailsShowAvailabilityPerBranch(): void
    {
        $crawler = $this->client->request('GET', '/catalogue/oeuvre/'.$this->work->getId());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($this->branch->getName(), $crawler->html());
        self::assertStringContainsString('1 disponible', $crawler->html());
    }

    public function testCatalogueShowsFrenchFallbackWhenNoCoverExists(): void
    {
        $crawler = $this->client->request('GET', '/catalogue', ['q' => $this->work->getTitle()]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Couverture non disponible', $crawler->html());
    }

    public function testCatalogueShowsCoverUrlWhenAvailable(): void
    {
        $this->work->getEditions()->first()->setCoverUrl('https://covers.example.test/test.jpg');
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/catalogue', ['q' => $this->work->getTitle()]);

        self::assertResponseIsSuccessful();
        self::assertSame(
            'https://covers.example.test/test.jpg',
            $crawler->filter('.book-cover img')->first()->attr('src'),
        );
    }

    public function testCatalogueResultsArePaginated(): void
    {
        $token = bin2hex(random_bytes(6));
        for ($index = 0; $index < 13; ++$index) {
            $work = new Work(sprintf('Paged work %s %02d', $token, $index));
            $edition = new Edition($work, EditionFormat::BOOK);
            $this->entityManager->persist($work);
            $this->entityManager->persist($edition);
        }
        $this->entityManager->flush();

        $firstPage = $this->client->request('GET', '/catalogue', ['q' => 'Paged work '.$token]);
        self::assertResponseIsSuccessful();
        self::assertCount(12, $firstPage->filter('.catalogue-card'));

        $secondPage = $this->client->request('GET', '/catalogue', ['q' => 'Paged work '.$token, 'page' => 2]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $secondPage->filter('.catalogue-card'));
    }
}
