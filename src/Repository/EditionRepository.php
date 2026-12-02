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

    /**
     * @param list<string> $isbns Normalized ISBN-13 and, when available, ISBN-10 aliases
     */
    public function findOneByIsbnAliases(array $isbns): ?Edition
    {
        return $this->createQueryBuilder('edition')
            ->where('edition.isbn IN (:isbns)')
            ->setParameter('isbns', $isbns)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findForUpdate(int $id): ?Edition
    {
        $this->assertActiveTransaction();
        $edition = $this->getEntityManager()->find(Edition::class, $id);

        if ($edition !== null) {
            $this->getEntityManager()->refresh($edition, LockMode::PESSIMISTIC_WRITE);
        }

        return $edition;
    }
}
