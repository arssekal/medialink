<?php

namespace App\Controller;

use App\Entity\Account;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Exception\CirculationException;
use App\Repository\LoanRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Ui\CirculationMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_MEMBER')]
final class MemberPortalController extends AbstractController
{
    #[Route('/mon-espace', name: 'member_dashboard', methods: ['GET'])]
    public function dashboard(
        LoanRepository $loanRepository,
        ReservationRepository $reservationRepository,
        PenaltyRepository $penaltyRepository,
    ): Response {
        $member = $this->currentMember();
        $activeLoans = $loanRepository->findActiveForMember($member);

        $canRenew = [];
        foreach ($activeLoans as $loan) {
            $canRenew[$loan->getId()] = !$reservationRepository->hasWaitingForEdition($loan->getCopy()->getEdition());
        }

        return $this->render('member/dashboard.html.twig', [
            'member' => $member,
            'active_loans' => $activeLoans,
            'loan_history' => $loanRepository->findHistoryForMember($member),
            'reservations' => $reservationRepository->findAllForMember($member),
            'penalties' => $penaltyRepository->findAllForMember($member),
            'can_renew' => $canRenew,
        ]);
    }

    #[Route('/mon-espace/prets/{id}/prolonger', name: 'member_loan_renew', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renewLoan(
        int $id,
        Request $request,
        LoanRepository $loanRepository,
        LoanService $loanService,
    ): Response {
        $member = $this->currentMember();
        $loan = $loanRepository->find($id);
        if (!$loan instanceof Loan || $loan->getMemberProfile()->getId() !== $member->getId()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('member_renew_'.$id, (string) $request->request->get('_token'))) {
            return $this->redirectToDashboardWithError('Le formulaire a expiré. Veuillez réessayer.');
        }

        try {
            $loanService->renew($id);
            $this->addFlash('success', 'Votre prêt a été prolongé.');
        } catch (CirculationException $exception) {
            $this->addFlash('danger', CirculationMessage::forException($exception));
        }

        return $this->redirectToRoute('member_dashboard');
    }

    #[Route('/mon-espace/reservations/{id}/annuler', name: 'member_reservation_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelReservation(
        int $id,
        Request $request,
        ReservationRepository $reservationRepository,
        ReservationService $reservationService,
    ): Response {
        $member = $this->currentMember();
        $reservation = $reservationRepository->find($id);
        if (!$reservation instanceof Reservation || $reservation->getMemberProfile()->getId() !== $member->getId()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('member_cancel_reservation_'.$id, (string) $request->request->get('_token'))) {
            return $this->redirectToDashboardWithError('Le formulaire a expiré. Veuillez réessayer.');
        }

        try {
            $reservationService->cancel($id);
            $this->addFlash('success', 'Votre réservation a été annulée.');
        } catch (CirculationException $exception) {
            $this->addFlash('danger', CirculationMessage::forException($exception));
        }

        return $this->redirectToRoute('member_dashboard');
    }

    #[Route('/catalogue/editions/{id}/reserver', name: 'member_reservation_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createReservation(
        int $id,
        Request $request,
        ReservationService $reservationService,
    ): Response {
        $member = $this->currentMember();
        if (!$this->isCsrfTokenValid('member_reserve_edition_'.$id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Le formulaire a expiré. Veuillez réessayer.');

            return $this->redirectToRoute('catalogue_show', ['id' => $id]);
        }

        $branchId = filter_var($request->request->get('pickup_branch'), FILTER_VALIDATE_INT);
        if ($branchId === false || $branchId <= 0 || $member->getId() === null) {
            $this->addFlash('danger', 'Veuillez sélectionner une médiathèque de retrait valide.');

            return $this->redirectToRoute('catalogue_show', ['id' => $id]);
        }

        try {
            $reservation = $reservationService->place($id, $member->getId(), $branchId);
            $this->addFlash(
                'success',
                $reservation->getStatus() === ReservationStatus::READY_FOR_PICKUP
                    ? 'La réservation est prête à être retirée.'
                    : 'Votre réservation a été ajoutée à la file d’attente.',
            );
        } catch (CirculationException $exception) {
            $this->addFlash('danger', CirculationMessage::forException($exception));
        }

        return $this->redirectToRoute('catalogue_show', ['id' => $id]);
    }

    private function currentMember(): MemberProfile
    {
        $account = $this->getUser();
        if (!$account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $member = $account->getMemberProfile();
        if (!$member instanceof MemberProfile || $member->getId() === null) {
            throw $this->createAccessDeniedException('Aucun profil adhérent n’est associé à ce compte.');
        }

        return $member;
    }

    private function redirectToDashboardWithError(string $message): Response
    {
        $this->addFlash('danger', $message);

        return $this->redirectToRoute('member_dashboard');
    }
}
