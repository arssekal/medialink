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
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_LIBRARIAN')]
class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->redirect(
            $this->container->get(AdminUrlGenerator::class)
                ->setController(WorkCrudController::class)
                ->setAction(Action::INDEX)
                ->generateUrl(),
        );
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
        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-copy');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-user-pen');
        yield MenuItem::linkTo(WorkAuthorCrudController::class, 'Auteurs des œuvres', 'fa fa-pen-nib');
        yield MenuItem::linkTo(EditionCreditCrudController::class, 'Crédits des éditions', 'fa fa-user-tag');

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
