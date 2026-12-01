<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Loan;
use App\Enum\LoanStatus;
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
