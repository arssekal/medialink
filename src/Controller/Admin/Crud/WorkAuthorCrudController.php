<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Work;
use App\Entity\WorkAuthor;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class WorkAuthorCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return WorkAuthor::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new WorkAuthor(
            $this->firstExistingEntity(Work::class),
            $this->firstExistingEntity(\App\Entity\Contributor::class),
            0,
        );
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('auteur d’œuvre')
            ->setEntityLabelInPlural('auteurs des œuvres')
            ->setSearchFields(['work.title', 'contributor.displayName'])
            ->setDefaultSort(['displayOrder' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield IntegerField::new('displayOrder', 'Ordre d’affichage');
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('work', 'Œuvre'))
            ->add(EntityFilter::new('contributor', 'Contributeur'));
    }
}
