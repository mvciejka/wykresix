<?php

namespace App\Repository;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * @template T of PomiarTetna|PomiarCisnienia
 * @extends ServiceEntityRepository<T>
 */
abstract class PomiarRepository extends ServiceEntityRepository
{
    /**
     * Pomiary właściciela z wybranego zakresu, od najstarszego.
     * Filtr konta dokłada warunek właściciela.
     *
     * @param array<string, array{?int, ?int}> $granice
     * @return list<T>
     */
    public function findWZakresie(?\DateTimeImmutable $od, ?\DateTimeImmutable $do, array $granice = []): array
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

        foreach ($granice as $pole => [$min, $max]) {
            if ($min !== null) {
                $qb->andWhere('p.'.$pole.' >= :'.$pole.'_min')->setParameter($pole.'_min', $min);
            }
            if ($max !== null) {
                $qb->andWhere('p.'.$pole.' <= :'.$pole.'_max')->setParameter($pole.'_max', $max);
            }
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
