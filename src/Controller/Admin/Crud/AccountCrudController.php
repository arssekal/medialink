<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Account;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class AccountCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Account::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('compte')
            ->setEntityLabelInPlural('comptes')
            ->setSearchFields(['email'])
            ->setDefaultSort(['email' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('email', 'Adresse e-mail');
        yield ArrayField::new('roles', 'Rôles');
        yield BooleanField::new('isActive', 'Compte actif');
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(TextFilter::new('email', 'Adresse e-mail'))
            ->add(BooleanFilter::new('isActive', 'Compte actif'));
    }
}
