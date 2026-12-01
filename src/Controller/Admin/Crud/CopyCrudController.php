<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Enum\CopyCondition;
use App\Enum\EditionFormat;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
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

    public function configureActions(Actions $actions): Actions
    {
        $canStartTransfer = fn (Copy $copy): bool => $copy->getCondition() === CopyCondition::GOOD
            && $copy->isAvailable()
            && $this->entityManager->getRepository(Reservation::class)->findNextWaitingForEdition($copy->getEdition()) === null;
        $canBorrow = fn (Copy $copy): bool => $canStartTransfer($copy)
            || ($copy->getCondition() === CopyCondition::GOOD
                && $copy->getAssignedReservation()?->getStatus() === ReservationStatus::READY_FOR_PICKUP
                && $copy->getAssignedReservation()?->getHoldUntil() !== null
                && $copy->getAssignedReservation()?->getHoldUntil() > new \DateTimeImmutable());

        $borrow = Action::new('borrowCopy', 'Emprunter')
            ->linkToRoute('admin_circulation_borrow', static fn (Copy $copy): array => ['id' => $copy->getId()])
            ->displayIf($canBorrow);
        $transfer = Action::new('startTransfer', 'Transférer')
            ->linkToRoute('admin_circulation_transfer_start', static fn (Copy $copy): array => ['id' => $copy->getId()])
            ->displayIf($canStartTransfer);
        $damage = Action::new('markDamaged', 'Marquer endommagé')
            ->linkToRoute('admin_circulation_copy_damage', static fn (Copy $copy): array => ['id' => $copy->getId()])
            ->displayIf(static fn (Copy $copy): bool => $copy->getCondition() === CopyCondition::GOOD);
        $restore = Action::new('restoreCopy', 'Restaurer')
            ->linkToRoute('admin_circulation_copy_restore', static fn (Copy $copy): array => ['id' => $copy->getId()])
            ->displayIf(static fn (Copy $copy): bool => $copy->getCondition() === CopyCondition::DAMAGED);

        return parent::configureActions($actions)
            ->add(Crud::PAGE_INDEX, $borrow)
            ->add(Crud::PAGE_DETAIL, $borrow)
            ->add(Crud::PAGE_INDEX, $transfer)
            ->add(Crud::PAGE_DETAIL, $transfer)
            ->add(Crud::PAGE_INDEX, $damage)
            ->add(Crud::PAGE_DETAIL, $damage)
            ->add(Crud::PAGE_INDEX, $restore)
            ->add(Crud::PAGE_DETAIL, $restore);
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
