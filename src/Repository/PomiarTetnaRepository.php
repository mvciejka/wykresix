<?php

namespace App\Repository;

use App\Entity\PomiarTetna;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends PomiarRepository<PomiarTetna>
 */
class PomiarTetnaRepository extends PomiarRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PomiarTetna::class);
    }
}
