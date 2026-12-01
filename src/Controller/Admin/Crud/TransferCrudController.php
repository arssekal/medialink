<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Transfer;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class TransferCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('transfert')
            ->setEntityLabelInPlural('transferts')
            ->setSearchFields(['copy.inventoryCode', 'sourceBranch.name', 'destinationBranch.name'])
            ->setDefaultSort(['startedAt' => 'DESC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('sourceBranch', 'Médiathèque de départ');
        yield AssociationField::new('destinationBranch', 'Médiathèque d’arrivée');
        yield ChoiceField::new('status', 'État')->setChoices([
            'En transit' => TransferStatus::IN_TRANSIT,
            'Reçu' => TransferStatus::RECEIVED,
            'Annulé' => TransferStatus::CANCELLED,
        ]);
        yield DateTimeField::new('startedAt', 'Démarré le');
        yield DateTimeField::new('receivedAt', 'Reçu le')->hideOnIndex();
    }

    public function configureActions(Actions $actions): Actions
    {
        $receive = Action::new('receiveTransfer', 'Réceptionner')
            ->linkToRoute('admin_circulation_transfer_receive', static fn (Transfer $transfer): array => ['id' => $transfer->getId()])
            ->displayIf(static fn (Transfer $transfer): bool => $transfer->getStatus() === TransferStatus::IN_TRANSIT);

        return parent::configureActions($actions)
            ->add(Crud::PAGE_INDEX, $receive)
            ->add(Crud::PAGE_DETAIL, $receive);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(EntityFilter::new('copy', 'Exemplaire'))
            ->add(EntityFilter::new('sourceBranch', 'Médiathèque de départ'))
            ->add(EntityFilter::new('destinationBranch', 'Médiathèque d’arrivée'))
            ->add(ChoiceFilter::new('status', 'État')->setChoices([
                'En transit' => TransferStatus::IN_TRANSIT,
                'Reçu' => TransferStatus::RECEIVED,
                'Annulé' => TransferStatus::CANCELLED,
            ]));
    }
}
