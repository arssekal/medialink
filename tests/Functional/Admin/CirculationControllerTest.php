<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Account;
use App\Entity\Branch;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\Work;
use App\Enum\CopyCondition;
use App\Enum\EditionFormat;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Service\LoanService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CirculationControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;
    private Account $librarian;
    private Account $memberAccount;
    private MemberProfile $member;
    private Branch $source;
    private Branch $destination;
    private Edition $edition;
    private Copy $copy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        $token = bin2hex(random_bytes(6));
        $this->source = new Branch('SRC'.$token, 'Source '.$token, '1 Test Street');
        $this->destination = new Branch('DST'.$token, 'Destination '.$token, '2 Test Street');
        $work = new Work('Functional work '.$token);
        $this->edition = new Edition($work, EditionFormat::BOOK);
        $this->copy = new Copy($this->edition, $this->source, 'INV-'.$token);
        $plan = new SubscriptionPlan('PLAN'.$token, 'Functional plan '.$token, 3, 14);
        $this->memberAccount = new Account('member-'.$token.'@example.test', 'test-hash');
        $this->member = new MemberProfile($this->memberAccount, $plan, 'MEM-'.$token);
        $this->librarian = new Account('librarian-'.$token.'@example.test', 'test-hash');
        $this->librarian->setRoles(['ROLE_LIBRARIAN']);

        foreach ([$this->source, $this->destination, $work, $this->edition, $this->copy, $plan, $this->memberAccount, $this->member, $this->librarian] as $entity) {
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

    public function testCirculationRoutesRequireStaffAuthorization(): void
    {
        $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/borrow');
        self::assertResponseRedirects();

        $this->client->loginUser($this->memberAccount);
        $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/borrow');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanBorrowAndReturnUsingSymfonyForms(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/borrow');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer l’emprunt')->form();
        $form['form[memberProfile]'] = (string) $this->member->getId();
        $this->client->submit($form);
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $loan = $this->entityManager->getRepository(Loan::class)->findOneBy(['copy' => $this->copy->getId()]);
        self::assertNotNull($loan);
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());

        $crawler = $this->client->request('GET', '/admin/circulation/loans/'.$loan->getId().'/return');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $closedLoan = $this->entityManager->getRepository(Loan::class)->find($loan->getId());
        self::assertSame(LoanStatus::RETURNED, $closedLoan?->getStatus());
    }

    public function testLibrarianCanRenewAndDeclareAnActiveLoanLost(): void
    {
        $this->client->loginUser($this->librarian);
        $loan = static::getContainer()->get(LoanService::class)->borrow($this->copy->getId(), $this->member->getId());

        $crawler = $this->client->request('GET', '/admin/circulation/loans/'.$loan->getId().'/renew');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $loan = $this->entityManager->getRepository(Loan::class)->find($loan->getId());
        self::assertSame(1, $loan?->getRenewalCount());

        $crawler = $this->client->request('GET', '/admin/circulation/loans/'.$loan->getId().'/lost');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $this->assertSame(
            LoanStatus::LOST,
            $this->entityManager->getRepository(Loan::class)->find($loan->getId())?->getStatus(),
        );
        $this->assertSame(
            CopyCondition::LOST,
            $this->entityManager->getRepository(Copy::class)->find($this->copy->getId())?->getCondition(),
        );
    }

    public function testReservationCanBeCreatedAndCancelledThroughTheBackOffice(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/admin/circulation/editions/'.$this->edition->getId().'/reservations/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Créer la réservation')->form();
        $form['form[memberProfile]'] = (string) $this->member->getId();
        $form['form[pickupBranch]'] = (string) $this->source->getId();
        $this->client->submit($form);
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $reservation = $this->entityManager->getRepository(Reservation::class)->findOneBy(['memberProfile' => $this->member->getId()]);
        self::assertNotNull($reservation);
        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $reservation->getStatus());

        $crawler = $this->client->request('GET', '/admin/circulation/reservations/'.$reservation->getId().'/cancel');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        self::assertSame(
            ReservationStatus::CANCELLED,
            $this->entityManager->getRepository(Reservation::class)->find($reservation->getId())?->getStatus(),
        );
    }

    public function testTransferCanBeStartedAndReceivedThroughBackOfficeActions(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/transfer');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Démarrer le transfert')->form();
        $form['form[destinationBranch]'] = (string) $this->destination->getId();
        $this->client->submit($form);
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        $transfer = $this->entityManager->getRepository(Transfer::class)->findOneBy(['copy' => $this->copy->getId()]);
        self::assertNotNull($transfer);
        self::assertSame(TransferStatus::IN_TRANSIT, $transfer->getStatus());

        $crawler = $this->client->request('GET', '/admin/circulation/transfers/'.$transfer->getId().'/receive');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        self::assertSame(
            TransferStatus::RECEIVED,
            $this->entityManager->getRepository(Transfer::class)->find($transfer->getId())?->getStatus(),
        );
        self::assertSame(
            $this->destination->getId(),
            $this->entityManager->getRepository(Copy::class)->find($this->copy->getId())?->getBranch()->getId(),
        );
    }

    public function testDamagedCopiesCanBeRestoredOnlyThroughServiceActions(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/damage');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        self::assertSame(CopyCondition::DAMAGED, $this->entityManager->getRepository(Copy::class)->find($this->copy->getId())?->getCondition());
        $crawler = $this->client->request('GET', '/admin/circulation/copies/'.$this->copy->getId().'/restore');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Confirmer')->form());
        self::assertResponseRedirects('/admin');

        $this->entityManager->clear();
        self::assertSame(CopyCondition::GOOD, $this->entityManager->getRepository(Copy::class)->find($this->copy->getId())?->getCondition());
    }

    public function testMissingCsrfTokenDoesNotCreateALoan(): void
    {
        $this->client->loginUser($this->librarian);
        $this->client->request('POST', '/admin/circulation/copies/'.$this->copy->getId().'/borrow', [
            'form' => ['memberProfile' => (string) $this->member->getId()],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->entityManager->getRepository(Loan::class)->findBy(['copy' => $this->copy->getId()]));
    }

    public function testBorrowActionIsHiddenWhenCopyHasAnActiveLoan(): void
    {
        $this->client->loginUser($this->librarian);
        $actionRoute = 'routeName=admin_circulation_borrow';
        $crawler = $this->client->request('GET', '/admin/copy');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($actionRoute, $crawler->html());
        $actionUrl = $crawler->filter('a.action-borrowCopy')->attr('href');
        self::assertNotNull($actionUrl);
        $this->client->request('GET', $actionUrl);
        self::assertResponseIsSuccessful();

        static::getContainer()->get(LoanService::class)->borrow($this->copy->getId(), $this->member->getId());
        $crawler = $this->client->request('GET', '/admin/copy');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($actionRoute, $crawler->html());
    }

    public function testReservedCopyPickupIsRestrictedToTheAssignedMember(): void
    {
        $otherToken = bin2hex(random_bytes(6));
        $otherAccount = new Account('other-'.$otherToken.'@example.test', 'test-hash');
        $otherPlan = new SubscriptionPlan('OTHER'.$otherToken, 'Other plan', 3, 14);
        $otherMember = new MemberProfile($otherAccount, $otherPlan, 'OTHER-'.$otherToken);
        foreach ([$otherAccount, $otherPlan, $otherMember] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        static::getContainer()->get(ReservationService::class)->place(
            $this->edition->getId(),
            $this->member->getId(),
            $this->source->getId(),
        );
        $this->client->loginUser($this->librarian);
        $url = '/admin/circulation/copies/'.$this->copy->getId().'/borrow';
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="form[memberProfile]"] option')->each(
            static fn ($option): ?string => $option->attr('value'),
        );
        self::assertContains((string) $this->member->getId(), $options);
        self::assertNotContains((string) $otherMember->getId(), $options);

        $csrfToken = $crawler->filter('input[name="form[_token]"]')->attr('value');
        $this->client->request('POST', $url, [
            'form' => [
                '_token' => $csrfToken,
                'memberProfile' => (string) $otherMember->getId(),
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->entityManager->getRepository(Loan::class)->findBy(['copy' => $this->copy]));

        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Enregistrer l’emprunt')->form();
        $form['form[memberProfile]'] = (string) $this->member->getId();
        $this->client->submit($form);
        self::assertResponseRedirects('/admin');
        self::assertCount(1, $this->entityManager->getRepository(Loan::class)->findBy(['copy' => $this->copy]));
    }
}
