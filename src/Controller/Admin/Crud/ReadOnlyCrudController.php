<?php

namespace App\Controller\Admin\Crud;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

abstract class ReadOnlyCrudController extends AdminCrudController
{
    public function configureActions(Actions $actions): Actions
    {
        return parent::configureActions($actions)
            ->remove(Crud::PAGE_INDEX, Action::NEW)
            ->remove(Crud::PAGE_INDEX, Action::EDIT)
            ->remove(Crud::PAGE_DETAIL, Action::EDIT);
    }

    public function new(AdminContext $context): never
    {
        throw new AccessDeniedHttpException('Cette rubrique est en lecture seule.');
    }

    public function edit(AdminContext $context): never
    {
        throw new AccessDeniedHttpException('Cette rubrique est en lecture seule.');
    }
}
