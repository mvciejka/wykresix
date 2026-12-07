<?php

namespace App\Repository;

use App\Entity\PomiarCisnienia;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PomiarCisnienia>
 */
class PomiarCisnieniaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PomiarCisnienia::class);
    }

    /**
     * Pomiary właściciela z wybranego zakresu, od najstarszego.
     * Filtr konta dokłada warunek właściciela.
     *
     * @return PomiarCisnienia[]
     */
    public function findWZakresie(?\DateTimeImmutable $od, ?\DateTimeImmutable $do): array
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.data_pomiaru', 'ASC')
            ->addOrderBy('p.id', 'ASC');
        if ($od !== null) {
            $qb->andWhere('p.data_pomiaru >= :od')->setParameter('od', $od);
        }
        if ($do !== null) {
            $qb->andWhere('p.data_pomiaru <= :do')->setParameter('do', $do);
        }

        return $qb->getQuery()->getResult();
    }

    public function findNajnowszaData(): ?\DateTimeImmutable
    {
        $data = $this->createQueryBuilder('p')
            ->select('MAX(p.data_pomiaru)')
            ->getQuery()
            ->getSingleScalarResult();
        if ($data instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($data);
        }
        if (!is_string($data) || $data === '') {
            return null;
        }

        $wynik = date_create_immutable($data);

        return $wynik === false ? null : $wynik;
    }
}
