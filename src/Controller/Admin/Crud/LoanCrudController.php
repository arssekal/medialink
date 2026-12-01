<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Loan;
use App\Enum\LoanStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class LoanCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('prêt')
            ->setEntityLabelInPlural('prêts')
            ->setSearchFields(['copy.inventoryCode', 'memberProfile.memberNumber', 'memberProfile.account.email'])
            ->setDefaultSort(['borrowedAt' => 'DESC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('memberProfile', 'Adhérent');
        yield ChoiceField::new('status', 'État')->setChoices([
            'En cours' => LoanStatus::ACTIVE,
            'Retourné' => LoanStatus::RETURNED,
            'Perdu' => LoanStatus::LOST,
        ]);
        yield DateTimeField::new('borrowedAt', 'Emprunté le');
        yield DateTimeField::new('dueAt', 'À rendre le');
        yield DateTimeField::new('returnedAt', 'Retourné le')->hideOnIndex();
        yield DateTimeField::new('lostAt', 'Déclaré perdu le')->hideOnIndex();
        yield IntegerField::new('renewalCount', 'Renouvellements');
    }

    public function configureActions(Actions $actions): Actions
    {
        $return = Action::new('returnLoan', 'Retourner')
            ->linkToRoute('admin_circulation_return', static fn (Loan $loan): array => ['id' => $loan->getId()])
            ->displayIf(static fn (Loan $loan): bool => $loan->isActive());
        $renew = Action::new('renewLoan', 'Prolonger')
            ->linkToRoute('admin_circulation_renew', static fn (Loan $loan): array => ['id' => $loan->getId()])
            ->displayIf(static fn (Loan $loan): bool => $loan->isActive());
        $lost = Action::new('declareLost', 'Déclarer perdu')
            ->linkToRoute('admin_circulation_lost', static fn (Loan $loan): array => ['id' => $loan->getId()])
            ->displayIf(static fn (Loan $loan): bool => $loan->isActive());

        return parent::configureActions($actions)
            ->add(Crud::PAGE_INDEX, $return)
            ->add(Crud::PAGE_DETAIL, $return)
            ->add(Crud::PAGE_INDEX, $renew)
            ->add(Crud::PAGE_DETAIL, $renew)
            ->add(Crud::PAGE_INDEX, $lost)
            ->add(Crud::PAGE_DETAIL, $lost);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('memberProfile', 'Adhérent'))
            ->add(ChoiceFilter::new('status', 'État')->setChoices([
                'En cours' => LoanStatus::ACTIVE,
                'Retourné' => LoanStatus::RETURNED,
                'Perdu' => LoanStatus::LOST,
            ]));
    }
}
