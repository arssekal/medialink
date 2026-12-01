<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Edition;
use App\Enum\EditionFormat;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class EditionCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new Edition($this->firstExistingEntity(\App\Entity\Work::class), EditionFormat::BOOK);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('édition')
            ->setEntityLabelInPlural('éditions')
            ->setSearchFields(['isbn', 'publisher', 'work.title'])
            ->setDefaultSort(['id' => 'DESC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('work', 'Œuvre')->autocomplete()
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield TextField::new('isbn', 'ISBN')->setMaxLength(13);
        yield TextField::new('publisher', 'Éditeur')->setMaxLength(180);
        yield IntegerField::new('publicationYear', 'Année de publication');
        yield ChoiceField::new('format', 'Format')->setChoices([
            'Livre' => EditionFormat::BOOK,
            'Bande dessinée' => EditionFormat::COMIC,
            'DVD' => EditionFormat::DVD,
        ]);
        yield TextField::new('coverUrl', 'URL de couverture')->hideOnIndex();
    }

    public function configureActions(Actions $actions): Actions
    {
        $reserve = Action::new('createReservation', 'Créer une réservation')
            ->linkToRoute('admin_circulation_reservation_new', static fn (Edition $edition): array => ['id' => $edition->getId()]);

        return parent::configureActions($actions)
            ->add(Crud::PAGE_INDEX, $reserve)
            ->add(Crud::PAGE_DETAIL, $reserve);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('work', 'Œuvre'))
            ->add(ChoiceFilter::new('format', 'Format')->setChoices([
                'Livre' => EditionFormat::BOOK,
                'Bande dessinée' => EditionFormat::COMIC,
                'DVD' => EditionFormat::DVD,
            ]));
    }
}
