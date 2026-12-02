<?php

namespace App\Controller\Admin\Crud;

use App\Entity\Account;
use App\Entity\MemberProfile;
use App\Entity\SubscriptionPlan;
use App\Repository\AccountRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MemberProfileCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return MemberProfile::class;
    }

    public function createEntity(string $entityFqcn): ?object
    {
        $account = $this->entityManager->getRepository(Account::class)->createQueryBuilder('account')
            ->leftJoin('account.memberProfile', 'profile')
            ->andWhere('profile.id IS NULL')
            ->orderBy('account.email', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$account instanceof Account) {
            throw new NotFoundHttpException('Aucun compte disponible pour créer un nouveau profil adhérent.');
        }

        return new MemberProfile(
            $account,
            $this->firstExistingEntity(SubscriptionPlan::class),
            '',
        );
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('adhérent')
            ->setEntityLabelInPlural('adhérents')
            ->setSearchFields(['memberNumber', 'firstName', 'lastName', 'account.email'])
            ->setDefaultSort(['memberNumber' => 'ASC'])
            ->setPaginatorPageSize(25)
            ->setEntityPermission('ROLE_LIBRARIAN');
    }

    public function configureFields(string $pageName): iterable
    {
        if ($pageName === Crud::PAGE_NEW) {
            yield AssociationField::new('account', 'Compte')
                ->setCrudController(AccountCrudController::class)
                ->setQueryBuilder(static fn (AccountRepository $repository) => $repository
                    ->createQueryBuilder('account')
                    ->leftJoin('account.memberProfile', 'profile')
                    ->andWhere('profile.id IS NULL')
                    ->orderBy('account.email', 'ASC'))
                ->autocomplete();
        } else {
            yield AssociationField::new('account', 'Compte')->onlyOnIndex();
            yield AssociationField::new('account', 'Compte')->onlyOnDetail();
        }

        yield AssociationField::new('subscriptionPlan', 'Formule d’abonnement')->autocomplete();
        yield TextField::new('memberNumber', 'Numéro d’adhérent')->setMaxLength(32);
        yield TextField::new('firstName', 'Prénom')->setMaxLength(100);
        yield TextField::new('lastName', 'Nom')->setMaxLength(100);
    }

    public function configureFilters(\EasyCorp\Bundle\EasyAdminBundle\Config\Filters $filters): \EasyCorp\Bundle\EasyAdminBundle\Config\Filters
    {
        return $filters
            ->add(TextFilter::new('memberNumber', 'Numéro d’adhérent'))
            ->add(EntityFilter::new('subscriptionPlan', 'Formule d’abonnement'));
    }
}
