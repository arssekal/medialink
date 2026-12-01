<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Contributor;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class ContributorCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contributor::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new Contributor('');
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('contributeur')
            ->setEntityLabelInPlural('contributeurs')
            ->setSearchFields(['displayName'])
            ->setDefaultSort(['displayName' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('displayName', 'Nom affiché')->setMaxLength(180);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters->add(TextFilter::new('displayName', 'Nom affiché'));
    }
}
