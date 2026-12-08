<?php

namespace App\Repository;

use App\Entity\PomiarCisnienia;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends PomiarRepository<PomiarCisnienia>
 */
class PomiarCisnieniaRepository extends PomiarRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PomiarCisnienia::class);
    }
}
