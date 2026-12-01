<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Edition;
use App\Entity\EditionCredit;
use App\Enum\EditionCreditRole;
use App\Enum\EditionFormat;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class EditionCreditCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return EditionCredit::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new EditionCredit(
            $this->firstExistingEntity(Edition::class),
            $this->firstExistingEntity(\App\Entity\Contributor::class),
            EditionCreditRole::TRANSLATOR,
        );
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('crédit d’édition')
            ->setEntityLabelInPlural('crédits des éditions')
            ->setSearchFields(['edition.isbn', 'edition.work.title', 'contributor.displayName'])
            ->setDefaultSort(['displayOrder' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle')->setChoices([
            'Traducteur' => EditionCreditRole::TRANSLATOR,
            'Illustrateur' => EditionCreditRole::ILLUSTRATOR,
        ]);
        yield IntegerField::new('displayOrder', 'Ordre d’affichage');
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(EntityFilter::new('contributor', 'Contributeur'))
            ->add(ChoiceFilter::new('role', 'Rôle')->setChoices([
                'Traducteur' => EditionCreditRole::TRANSLATOR,
                'Illustrateur' => EditionCreditRole::ILLUSTRATOR,
            ]));
    }
}
