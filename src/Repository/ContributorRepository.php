<?php

namespace App\Repository;

use App\Entity\Contributor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Contributor> */
class ContributorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contributor::class);
    }

    public function findOneByNormalizedDisplayName(string $displayName): ?Contributor
    {
        return $this->createQueryBuilder('contributor')
            ->where('LOWER(TRIM(contributor.displayName)) = :displayName')
            ->setParameter('displayName', mb_strtolower(trim($displayName)))
            ->orderBy('contributor.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
