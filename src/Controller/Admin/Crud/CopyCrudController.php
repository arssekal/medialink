<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Copy;
use App\Enum\CopyCondition;
use App\Enum\EditionFormat;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class CopyCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        return new Copy(
            $this->firstExistingEntity(\App\Entity\Edition::class),
            $this->firstExistingEntity(\App\Entity\Branch::class),
            '',
        );
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('exemplaire')
            ->setEntityLabelInPlural('exemplaires')
            ->setSearchFields(['inventoryCode', 'edition.isbn', 'edition.work.title'])
            ->setDefaultSort(['inventoryCode' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('inventoryCode', 'Code inventaire')->setMaxLength(64);
        yield AssociationField::new('edition', 'Édition')->autocomplete()
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield AssociationField::new('branch', 'Médiathèque')->autocomplete()
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield ChoiceField::new('condition', 'État')->setChoices([
            'Bon' => CopyCondition::GOOD,
            'Endommagé' => CopyCondition::DAMAGED,
            'Perdu' => CopyCondition::LOST,
        ])->onlyOnIndex();
        yield ChoiceField::new('condition', 'État')->setChoices([
            'Bon' => CopyCondition::GOOD,
            'Endommagé' => CopyCondition::DAMAGED,
            'Perdu' => CopyCondition::LOST,
        ])->onlyOnDetail();
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(EntityFilter::new('branch', 'Médiathèque'))
            ->add(ChoiceFilter::new('condition', 'État')->setChoices([
                'Bon' => CopyCondition::GOOD,
                'Endommagé' => CopyCondition::DAMAGED,
                'Perdu' => CopyCondition::LOST,
            ]));
    }
}
