<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Penalty;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class PenaltyCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('pénalité')
            ->setEntityLabelInPlural('pénalités')
            ->setSearchFields(['loan.id', 'amount'])
            ->setDefaultSort(['assessedAt' => 'DESC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('loan', 'Prêt');
        yield TextField::new('amount', 'Montant (MAD)');
        yield DateTimeField::new('assessedAt', 'Évaluée le');
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters->add(EntityFilter::new('loan', 'Prêt'));
    }
}
