<?php

namespace App\Controller\Admin;

use App\Entity\Branch;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyCondition;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\CirculationException;
use App\Repository\BranchRepository;
use App\Repository\MemberProfileRepository;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\TransferService;
use App\Ui\CirculationMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class CirculationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanService $loanService,
        private readonly ReservationService $reservationService,
        private readonly TransferService $transferService,
    ) {
    }

    #[Route('/admin/circulation/copies/{id}/borrow', name: 'admin_circulation_borrow', methods: ['GET', 'POST'])]
    public function borrow(int $id, Request $request): Response
    {
        $copy = $this->findEntity(Copy::class, $id);
        $this->requireBorrowEligible($copy);
        $assignedReservation = $copy->getAssignedReservation();
        $form = $this->createFormBuilder(null, ['method' => 'POST', 'csrf_token_id' => 'circulation_borrow'])
            ->add('memberProfile', EntityType::class, [
                'class' => MemberProfile::class,
                'choice_label' => static fn (MemberProfile $member): string => (string) $member,
                'query_builder' => static function (MemberProfileRepository $repository) use ($assignedReservation) {
                    $queryBuilder = $repository->createQueryBuilder('mp')
                        ->join('mp.account', 'a')
                        ->andWhere('a.isActive = :active')
                        ->setParameter('active', true)
                        ->orderBy('mp.memberNumber', 'ASC');

                    if ($assignedReservation !== null) {
                        $queryBuilder->andWhere('mp.id = :assignedMember')
                            ->setParameter('assignedMember', $assignedReservation->getMemberProfile()->getId());
                    }

                    return $queryBuilder;
                },
                'label' => 'Adhérent',
                'placeholder' => 'Choisir un adhérent',
            ])
            ->add('submit', SubmitType::class, ['label' => 'Enregistrer l’emprunt'])
            ->getForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var MemberProfile $member */
            $member = $form->get('memberProfile')->getData();
            $this->perform(
                fn () => $this->loanService->borrow($id, $member->getId()),
                'Emprunt enregistré.',
            );

            return $this->redirectToRoute('admin');
        }

        return $this->renderForm($form, 'Nouvel emprunt', sprintf('Exemplaire %s', $copy->getInventoryCode()));
    }

    #[Route('/admin/circulation/loans/{id}/return', name: 'admin_circulation_return', methods: ['GET', 'POST'])]
    public function returnLoan(int $id, Request $request): Response
    {
        $loan = $this->findEntity(Loan::class, $id);
        $this->requireLoanActive($loan);

        return $this->confirm(
            $request,
            'circulation_return',
            'Confirmer le retour',
            sprintf('Retourner le prêt de l’exemplaire %s ?', $loan->getCopy()->getInventoryCode()),
            fn () => $this->loanService->returnLoan($id),
            'Retour enregistré.',
        );
    }

    #[Route('/admin/circulation/loans/{id}/renew', name: 'admin_circulation_renew', methods: ['GET', 'POST'])]
    public function renewLoan(int $id, Request $request): Response
    {
        $loan = $this->findEntity(Loan::class, $id);
        $this->requireLoanActive($loan);

        return $this->confirm(
            $request,
            'circulation_renew',
            'Confirmer la prolongation',
            sprintf('Prolonger le prêt de l’exemplaire %s ?', $loan->getCopy()->getInventoryCode()),
            fn () => $this->loanService->renew($id),
            'Prêt prolongé.',
        );
    }

    #[Route('/admin/circulation/loans/{id}/lost', name: 'admin_circulation_lost', methods: ['GET', 'POST'])]
    public function declareLost(int $id, Request $request): Response
    {
        $loan = $this->findEntity(Loan::class, $id);
        $this->requireLoanActive($loan);

        return $this->confirm(
            $request,
            'circulation_lost',
            'Confirmer la perte',
            sprintf('Déclarer perdu l’exemplaire %s et clôturer son prêt ?', $loan->getCopy()->getInventoryCode()),
            fn () => $this->loanService->declareLost($loan->getCopy()->getId(), null, $id),
            'Exemplaire déclaré perdu et prêt clôturé.',
        );
    }

    #[Route('/admin/circulation/editions/{id}/reservations/new', name: 'admin_circulation_reservation_new', methods: ['GET', 'POST'])]
    public function createReservation(int $id, Request $request): Response
    {
        $edition = $this->findEntity(Edition::class, $id);
        $form = $this->createFormBuilder(null, ['method' => 'POST', 'csrf_token_id' => 'circulation_reservation'])
            ->add('memberProfile', EntityType::class, [
                'class' => MemberProfile::class,
                'choice_label' => static fn (MemberProfile $member): string => (string) $member,
                'query_builder' => static fn (MemberProfileRepository $repository) => $repository->createQueryBuilder('mp')
                    ->join('mp.account', 'a')
                    ->andWhere('a.isActive = :active')
                    ->setParameter('active', true)
                    ->orderBy('mp.memberNumber', 'ASC'),
                'label' => 'Adhérent',
                'placeholder' => 'Choisir un adhérent',
            ])
            ->add('pickupBranch', EntityType::class, [
                'class' => Branch::class,
                'choice_label' => 'name',
                'query_builder' => static fn (BranchRepository $repository) => $repository->createQueryBuilder('b')->orderBy('b.name', 'ASC'),
                'label' => 'Médiathèque de retrait',
                'placeholder' => 'Choisir une médiathèque',
            ])
            ->add('submit', SubmitType::class, ['label' => 'Créer la réservation'])
            ->getForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var MemberProfile $member */
            $member = $form->get('memberProfile')->getData();
            /** @var Branch $branch */
            $branch = $form->get('pickupBranch')->getData();
            $this->perform(
                fn () => $this->reservationService->place($id, $member->getId(), $branch->getId()),
                'Réservation créée.',
            );

            return $this->redirectToRoute('admin');
        }

        return $this->renderForm($form, 'Nouvelle réservation', (string) $edition);
    }

    #[Route('/admin/circulation/reservations/{id}/cancel', name: 'admin_circulation_reservation_cancel', methods: ['GET', 'POST'])]
    public function cancelReservation(int $id, Request $request): Response
    {
        $reservation = $this->findEntity(Reservation::class, $id);
        $this->requireReservationActive($reservation);

        return $this->confirm(
            $request,
            'circulation_reservation_cancel',
            'Confirmer l’annulation',
            sprintf('Annuler la réservation #%d ?', $id),
            fn () => $this->reservationService->cancel($id),
            'Réservation annulée.',
        );
    }

    #[Route('/admin/circulation/copies/{id}/transfer', name: 'admin_circulation_transfer_start', methods: ['GET', 'POST'])]
    public function startTransfer(int $id, Request $request): Response
    {
        $copy = $this->findEntity(Copy::class, $id);
        $this->requireCopyAvailable($copy, true);
        $form = $this->createFormBuilder(null, ['method' => 'POST', 'csrf_token_id' => 'circulation_transfer_start'])
            ->add('destinationBranch', EntityType::class, [
                'class' => Branch::class,
                'choice_label' => 'name',
                'query_builder' => fn (BranchRepository $repository) => $repository->createQueryBuilder('b')
                    ->andWhere('b.id != :currentBranch')
                    ->setParameter('currentBranch', $copy->getBranch()->getId())
                    ->orderBy('b.name', 'ASC'),
                'label' => 'Médiathèque destinataire',
                'placeholder' => 'Choisir une médiathèque',
            ])
            ->add('submit', SubmitType::class, ['label' => 'Démarrer le transfert'])
            ->getForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Branch $destination */
            $destination = $form->get('destinationBranch')->getData();
            $this->perform(
                fn () => $this->transferService->start($id, $destination->getId()),
                'Transfert démarré.',
            );

            return $this->redirectToRoute('admin');
        }

        return $this->renderForm($form, 'Démarrer un transfert', sprintf('Exemplaire %s — départ : %s', $copy->getInventoryCode(), $copy->getBranch()->getName()));
    }

    #[Route('/admin/circulation/transfers/{id}/receive', name: 'admin_circulation_transfer_receive', methods: ['GET', 'POST'])]
    public function receiveTransfer(int $id, Request $request): Response
    {
        $transfer = $this->findEntity(Transfer::class, $id);
        if ($transfer->getStatus() !== TransferStatus::IN_TRANSIT) {
            throw $this->createNotFoundException('Ce transfert n’est plus en transit.');
        }

        return $this->confirm(
            $request,
            'circulation_transfer_receive',
            'Confirmer la réception',
            sprintf('Réceptionner le transfert de l’exemplaire %s ?', $transfer->getCopy()->getInventoryCode()),
            fn () => $this->transferService->receive($id),
            'Transfert réceptionné.',
        );
    }

    #[Route('/admin/circulation/copies/{id}/damage', name: 'admin_circulation_copy_damage', methods: ['GET', 'POST'])]
    public function markDamaged(int $id, Request $request): Response
    {
        $copy = $this->findEntity(Copy::class, $id);
        if ($copy->getCondition() !== CopyCondition::GOOD) {
            throw $this->createNotFoundException('Seul un exemplaire en bon état peut être marqué endommagé.');
        }

        return $this->confirm(
            $request,
            'circulation_copy_damage',
            'Confirmer l’endommagement',
            sprintf('Marquer l’exemplaire %s comme endommagé ?', $copy->getInventoryCode()),
            fn () => $this->loanService->markCopyDamaged($id),
            'Exemplaire marqué endommagé.',
        );
    }

    #[Route('/admin/circulation/copies/{id}/restore', name: 'admin_circulation_copy_restore', methods: ['GET', 'POST'])]
    public function restoreCopy(int $id, Request $request): Response
    {
        $copy = $this->findEntity(Copy::class, $id);
        if ($copy->getCondition() !== CopyCondition::DAMAGED) {
            throw $this->createNotFoundException('Seul un exemplaire endommagé peut être restauré.');
        }

        return $this->confirm(
            $request,
            'circulation_copy_restore',
            'Confirmer la remise en état',
            sprintf('Remettre en état l’exemplaire %s ?', $copy->getInventoryCode()),
            fn () => $this->loanService->restoreCopy($id),
            'Exemplaire restauré et remis en circulation.',
        );
    }

    private function confirm(
        Request $request,
        string $tokenId,
        string $title,
        string $message,
        callable $operation,
        string $successMessage,
    ): Response {
        $form = $this->createFormBuilder(null, [
            'method' => 'POST',
            'csrf_token_id' => $tokenId,
        ])->add('submit', SubmitType::class, ['label' => 'Confirmer'])->getForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->perform($operation, $successMessage);

            return $this->redirectToRoute('admin');
        }

        return $this->renderForm($form, $title, $message);
    }

    private function perform(callable $operation, string $successMessage): void
    {
        try {
            $operation();
            $this->addFlash('success', $successMessage);
        } catch (CirculationException $exception) {
            $this->addFlash('danger', CirculationMessage::forException($exception));
        }
    }

    private function renderForm(FormInterface $form, string $title, string $description): Response
    {
        return $this->render('admin/circulation/form.html.twig', [
            'form' => $form,
            'title' => $title,
            'description' => $description,
        ]);
    }

    private function findEntity(string $className, int $id): object
    {
        return $this->entityManager->getRepository($className)->find($id)
            ?? throw $this->createNotFoundException(sprintf('%s #%d est introuvable.', $className, $id));
    }

    private function requireLoanActive(Loan $loan): void
    {
        if ($loan->getStatus() !== LoanStatus::ACTIVE) {
            throw $this->createNotFoundException('Seul un prêt en cours peut être modifié.');
        }
    }

    private function requireReservationActive(Reservation $reservation): void
    {
        if (!in_array($reservation->getStatus(), [
            ReservationStatus::WAITING,
            ReservationStatus::IN_TRANSIT,
            ReservationStatus::READY_FOR_PICKUP,
        ], true)) {
            throw $this->createNotFoundException('Seule une réservation active peut être annulée.');
        }
    }

    private function requireCopyAvailable(Copy $copy, bool $mustServeQueue): void
    {
        if ($copy->getCondition() !== CopyCondition::GOOD
            || !$copy->isAvailable()
            || ($mustServeQueue && $this->entityManager->getRepository(Reservation::class)->findNextWaitingForEdition($copy->getEdition()) !== null)) {
            throw $this->createNotFoundException('Cet exemplaire n’est pas disponible pour cette opération.');
        }
    }

    private function requireBorrowEligible(Copy $copy): void
    {
        $reservation = $copy->getAssignedReservation();
        if ($copy->getCondition() === CopyCondition::GOOD
            && $reservation?->getStatus() === ReservationStatus::READY_FOR_PICKUP
            && $reservation->getHoldUntil() !== null
            && $reservation->getHoldUntil() > new \DateTimeImmutable()) {
            return;
        }

        $this->requireCopyAvailable($copy, true);
    }
}
