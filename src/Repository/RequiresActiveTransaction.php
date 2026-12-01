<?php

namespace App\Repository;

trait RequiresActiveTransaction
{
    protected function assertActiveTransaction(): void
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new \LogicException('Pessimistic locks require an active transaction.');
        }
    }
}
