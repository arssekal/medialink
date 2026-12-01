<?php

namespace App\Repository;

use App\Entity\Edition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Edition> */
class EditionRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    public function findOneByIsbn(string $isbn): ?Edition
    {
        $normalized = strtoupper((string) preg_replace('/[\s-]+/', '', trim($isbn)));

        return $this->findOneBy(['isbn' => $normalized]);
    }

    public function findForUpdate(int $id): ?Edition
    {
        $this->assertActiveTransaction();

        return $this->getEntityManager()->find(Edition::class, $id, LockMode::PESSIMISTIC_WRITE);
    }
}
