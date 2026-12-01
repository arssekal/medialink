<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Work;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class WorkCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new Work('');
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('œuvre')
            ->setEntityLabelInPlural('œuvres')
            ->setSearchFields(['title', 'description'])
            ->setDefaultSort(['title' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', 'Titre')->setMaxLength(255);
        yield TextareaField::new('description', 'Description')->setNumOfRows(5);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters->add(TextFilter::new('title', 'Titre'));
    }
}
