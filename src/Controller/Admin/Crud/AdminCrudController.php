<?php

namespace App\Controller\Admin\Crud;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

abstract class AdminCrudController extends AbstractCrudController
{
    public function __construct(protected EntityManagerInterface $entityManager)
    {
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->remove(Crud::PAGE_INDEX, Action::DELETE)
            ->remove(Crud::PAGE_DETAIL, Action::DELETE);
    }

    public function delete(AdminContext $context): never
    {
        throw new AccessDeniedHttpException('La suppression des enregistrements est désactivée.');
    }

    public function batchDelete(AdminContext $context, BatchActionDto $batchActionDto): never
    {
        throw new AccessDeniedHttpException('La suppression des enregistrements est désactivée.');
    }

    protected function firstExistingEntity(string $entityFqcn): object
    {
        return $this->entityManager->getRepository($entityFqcn)->findOneBy([])
            ?? throw new NotFoundHttpException(sprintf(
                'Créez d’abord au moins un enregistrement de type %s.',
                $entityFqcn,
            ));
    }
}
