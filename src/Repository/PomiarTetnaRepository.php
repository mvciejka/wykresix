<?php

namespace App\Repository;

use App\Entity\PomiarTetna;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PomiarTetna>
 */
class PomiarTetnaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PomiarTetna::class);
    }

    /**
     * Pomiary właściciela z wybranego zakresu, od najstarszego.
     * Filtr konta dokłada warunek właściciela.
     *
     * @return PomiarTetna[]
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

//    /**
//     * @return PomiarTetna[] Returns an array of PomiarTetna objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('p.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?PomiarTetna
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
