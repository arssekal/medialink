<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Branch;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class BranchCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Branch::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new Branch('', '', '');
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('médiathèque')
            ->setEntityLabelInPlural('médiathèques')
            ->setSearchFields(['code', 'name', 'address'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('code', 'Code')->setMaxLength(32);
        yield TextField::new('name', 'Nom')->setMaxLength(120);
        yield TextField::new('address', 'Adresse')->setMaxLength(255);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(TextFilter::new('code', 'Code'))
            ->add(TextFilter::new('name', 'Nom'));
    }
}
