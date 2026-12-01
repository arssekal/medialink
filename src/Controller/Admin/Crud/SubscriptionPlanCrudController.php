<?php

namespace App\Controller\Admin\Crud;

use App\Entity\SubscriptionPlan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class SubscriptionPlanCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return SubscriptionPlan::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new SubscriptionPlan('', '', 1, 1);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('formule d’abonnement')
            ->setEntityLabelInPlural('formules d’abonnement')
            ->setSearchFields(['code', 'name'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('code', 'Code')->setMaxLength(32);
        yield TextField::new('name', 'Nom')->setMaxLength(100);
        yield IntegerField::new('maxActiveLoans', 'Nombre maximal de prêts actifs');
        yield IntegerField::new('loanDurationDays', 'Durée du prêt (jours)');
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(TextFilter::new('code', 'Code'))
            ->add(TextFilter::new('name', 'Nom'));
    }
}
