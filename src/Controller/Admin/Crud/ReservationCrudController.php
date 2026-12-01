<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class ReservationCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('réservation')
            ->setEntityLabelInPlural('réservations')
            ->setSearchFields(['edition.isbn', 'edition.work.title', 'memberProfile.memberNumber', 'pickupBranch.name'])
            ->setDefaultSort(['createdAt' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Édition');
        yield AssociationField::new('memberProfile', 'Adhérent');
        yield AssociationField::new('pickupBranch', 'Médiathèque de retrait');
        yield AssociationField::new('assignedCopy', 'Exemplaire attribué');
        yield ChoiceField::new('status', 'État')->setChoices([
            'En attente' => ReservationStatus::WAITING,
            'En transfert' => ReservationStatus::IN_TRANSIT,
            'Prête au retrait' => ReservationStatus::READY_FOR_PICKUP,
            'Honorée' => ReservationStatus::FULFILLED,
            'Annulée' => ReservationStatus::CANCELLED,
            'Expirée' => ReservationStatus::EXPIRED,
        ]);
        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('readyAt', 'Prête depuis le')->hideOnIndex();
        yield DateTimeField::new('holdUntil', 'À retirer avant le')->hideOnIndex();
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancelReservation', 'Annuler')
            ->linkToRoute('admin_circulation_reservation_cancel', static fn (Reservation $reservation): array => ['id' => $reservation->getId()])
            ->displayIf(static fn (Reservation $reservation): bool => in_array($reservation->getStatus(), [
                ReservationStatus::WAITING,
                ReservationStatus::IN_TRANSIT,
                ReservationStatus::READY_FOR_PICKUP,
            ], true));

        return parent::configureActions($actions)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(EntityFilter::new('memberProfile', 'Adhérent'))
            ->add(EntityFilter::new('pickupBranch', 'Médiathèque de retrait'))
            ->add(ChoiceFilter::new('status', 'État')->setChoices([
                'En attente' => ReservationStatus::WAITING,
                'En transfert' => ReservationStatus::IN_TRANSIT,
                'Prête au retrait' => ReservationStatus::READY_FOR_PICKUP,
                'Honorée' => ReservationStatus::FULFILLED,
                'Annulée' => ReservationStatus::CANCELLED,
                'Expirée' => ReservationStatus::EXPIRED,
            ]));
    }
}
