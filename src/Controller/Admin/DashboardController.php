<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Crud\BranchCrudController;
use App\Controller\Admin\Crud\ContributorCrudController;
use App\Controller\Admin\Crud\CopyCrudController;
use App\Controller\Admin\Crud\EditionCreditCrudController;
use App\Controller\Admin\Crud\EditionCrudController;
use App\Controller\Admin\Crud\LoanCrudController;
use App\Controller\Admin\Crud\MemberProfileCrudController;
use App\Controller\Admin\Crud\PenaltyCrudController;
use App\Controller\Admin\Crud\ReservationCrudController;
use App\Controller\Admin\Crud\SubscriptionPlanCrudController;
use App\Controller\Admin\Crud\TransferCrudController;
use App\Controller\Admin\Crud\WorkAuthorCrudController;
use App\Controller\Admin\Crud\WorkCrudController;
use App\Repository\BranchRepository;
use App\Service\StatisticsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_LIBRARIAN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly StatisticsService $statisticsService,
        private readonly BranchRepository $branchRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function index(): Response
    {
        $request = $this->requestStack->getCurrentRequest()
            ?? throw new \LogicException('The statistics dashboard requires an active HTTP request.');
        $today = new \DateTimeImmutable('today');
        $defaultStart = $today->modify('first day of this month')->modify('-11 months');
        $startInput = $request->query->get('start');
        $endInput = $request->query->get('end');
        $startDate = $startInput === null ? $defaultStart : $this->parseDate($startInput);
        $endDate = $endInput === null ? $today : $this->parseDate($endInput);
        $filterError = $startDate === null || $endDate === null;

        if (!$filterError) {
            $monthSpan = ((int) $endDate->format('Y') - (int) $startDate->format('Y')) * 12
                + (int) $endDate->format('n') - (int) $startDate->format('n');
            $filterError = $startDate > $endDate || $monthSpan > 59;
        }

        if ($filterError) {
            $startDate = $defaultStart;
            $endDate = $today;
        }

        $branches = $this->branchRepository->findBy([], ['name' => 'ASC']);
        $branchInput = $request->query->get('branch');
        $branchId = null;
        if ($branchInput !== null && $branchInput !== '') {
            $validatedBranchId = filter_var($branchInput, FILTER_VALIDATE_INT);
            if ($validatedBranchId === false || $validatedBranchId <= 0 || $this->branchRepository->find($validatedBranchId) === null) {
                $filterError = true;
            } else {
                $branchId = $validatedBranchId;
            }
        }

        return $this->render('admin/statistics.html.twig', [
            'statistics' => $this->statisticsService->getDashboardStatistics($startDate, $endDate, $branchId),
            'branches' => $branches,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'selected_branch' => $branchId,
            'filter_error' => $filterError,
        ]);
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value
                ? $date
                : null;
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('MediaLink')
            ->setTranslationDomain('messages')
            ->setDefaultColorScheme('light');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Statistiques', 'fa fa-chart-line');
        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-copy');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-user-pen');
        yield MenuItem::linkTo(WorkAuthorCrudController::class, 'Auteurs des œuvres', 'fa fa-pen-nib');
        yield MenuItem::linkTo(EditionCreditCrudController::class, 'Crédits des éditions', 'fa fa-user-tag');

        yield MenuItem::section('Open Library');
        yield MenuItem::linkToRoute('Importer par ISBN', 'fa fa-cloud-arrow-down', 'admin_open_library_import');

        yield MenuItem::section('Réseau');
        yield MenuItem::linkTo(BranchCrudController::class, 'Médiathèques', 'fa fa-building');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-book-reader');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-bookmark');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-coins');

        yield MenuItem::section('Administration');
        yield MenuItem::linkTo(MemberProfileCrudController::class, 'Adhérents', 'fa fa-users');
        yield MenuItem::linkTo(SubscriptionPlanCrudController::class, 'Formules d’abonnement', 'fa fa-id-card');
    }
}
