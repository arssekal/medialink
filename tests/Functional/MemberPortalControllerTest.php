<?php

namespace App\Tests\Functional;

use App\Entity\Account;
use App\Entity\Branch;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Enum\EditionFormat;
use App\Enum\LoanStatus;
use App\Service\LoanService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MemberPortalControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;
    private Account $account;
    private MemberProfile $member;
    private Branch $branch;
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
        $this->branch = new Branch('MEM'.$token, 'Member '.$token, '10 Member Street');
        $work = new Work('Portal work '.$token);
        $this->edition = new Edition($work, EditionFormat::BOOK);
        $this->copy = new Copy($this->edition, $this->branch, 'MEM-INV-'.$token);
        $plan = new SubscriptionPlan('MEMPLAN'.$token, 'Member test plan', 3, 14);
        $this->account = new Account('portal-'.$token.'@example.test', 'test-hash');
        $this->member = new MemberProfile($this->account, $plan, 'MEMBER-'.$token, 'Amina', 'El Amrani');

        foreach ([$this->branch, $work, $this->edition, $this->copy, $plan, $this->account, $this->member] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $this->client->loginUser($this->account);
    }

    protected function tearDown(): void
    {
        while ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testMemberDashboardShowsTheirOwnLoanAndReservation(): void
    {
        $loan = static::getContainer()->get(LoanService::class)->borrow($this->copy->getId(), $this->member->getId());
        static::getContainer()->get(ReservationService::class)->place(
            $this->edition->getId(),
            $this->member->getId(),
            $this->branch->getId(),
        );
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', '/mon-espace');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Bonjour, Amina El Amrani', $crawler->html());
        self::assertStringContainsString('Portal work', $crawler->html());
        self::assertStringContainsString('Prêts en cours', $crawler->html());
        self::assertStringContainsString('Mes réservations', $crawler->html());
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
    }

    public function testDashboardFallsBackToEmailForProfilesWithoutNames(): void
    {
        $this->member->setFirstName(null)->setLastName(null);
        $this->entityManager->flush();
        $crawler = $this->client->request('GET', '/mon-espace');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Bonjour, '.$this->account->getEmail(), $crawler->html());
    }

    public function testStaffAccountCannotAccessMemberPortal(): void
    {
        $staff = new Account('staff-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $staff->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($staff);
        $this->entityManager->flush();
        $this->client->loginUser($staff);

        $this->client->request('GET', '/mon-espace');

        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberCanCreateAnEditionReservation(): void
    {
        $crawler = $this->client->request('GET', '/catalogue/oeuvre/'.$this->edition->getWork()->getId());
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Réserver')->form();
        $form['pickup_branch'] = (string) $this->branch->getId();
        $this->client->submit($form);

        self::assertResponseRedirects('/catalogue/oeuvre/'.$this->edition->getWork()->getId());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $reservation = $this->entityManager->getRepository(Reservation::class)->findOneBy([
            'edition' => $this->edition,
            'memberProfile' => $this->member,
        ]);
        self::assertNotNull($reservation);
    }

    public function testMemberCannotRenewAnotherMembersLoan(): void
    {
        $otherAccount = new Account('other-'.bin2hex(random_bytes(6)).'@example.test', 'test-hash');
        $otherPlan = new SubscriptionPlan('OTHER'.bin2hex(random_bytes(4)), 'Other plan', 2, 14);
        $otherMember = new MemberProfile($otherAccount, $otherPlan, 'OTHER'.bin2hex(random_bytes(4)));
        $otherCopy = new Copy(
            new Edition(new Work('Other member work'), EditionFormat::BOOK),
            $this->branch,
            'OTHER-INV-'.bin2hex(random_bytes(4)),
        );
        $otherWork = $otherCopy->getEdition()->getWork();
        $otherEdition = $otherCopy->getEdition();
        foreach ([$otherAccount, $otherPlan, $otherMember, $otherWork, $otherEdition, $otherCopy] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $loan = static::getContainer()->get(LoanService::class)->borrow($otherCopy->getId(), $otherMember->getId());
        $this->client->request('POST', '/mon-espace/prets/'.$loan->getId().'/prolonger');

        self::assertResponseStatusCodeSame(404);
        $this->entityManager->refresh($loan);
        self::assertSame(0, $loan->getRenewalCount());
    }
}
