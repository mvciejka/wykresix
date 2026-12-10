<?php

namespace App\Repository;

use App\Entity\Udostepnienie;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class UdostepnienieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Udostepnienie::class);
    }

    public function mojeUdostepnienia(int $wlascicielId): array
    {
        return $this->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                'SELECT s.*, u.email
                 FROM udostepnienie s
                 JOIN uzytkownik u ON u.id = s.odbiorca_id
                 WHERE s.wlasciciel_id = :id
                 ORDER BY s.id DESC',
                ['id' => $wlascicielId]
            );
    }

    public function otrzymaneUdostepnienia(int $odbiorcaId): array
    {
        return $this->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                'SELECT s.wlasciciel_id, u.email,
                        u.imie, u.nazwisko
                 FROM udostepnienie s
                 JOIN uzytkownik u ON u.id = s.wlasciciel_id
                 WHERE s.odbiorca_id = :id
                 AND s.status_zgody = :status
                 AND s.data_zgody IS NOT NULL
                 AND u.status_konta = :konto',
                [
                    'id' => $odbiorcaId,
                    'status' => Udostepnienie::AKTYWNA,
                    'konto' => 'aktywne'
                ]
            );
    }

    public function maDostep(
        int $wlascicielId,
        int $odbiorcaId
    ): bool {
        return (bool) $this->getEntityManager()
            ->getConnection()
            ->fetchOne(
                'SELECT COUNT(*)
                 FROM udostepnienie s
                 JOIN uzytkownik u ON u.id = s.wlasciciel_id
                 WHERE s.wlasciciel_id = :wlasciciel
                 AND s.odbiorca_id = :odbiorca
                 AND s.status_zgody = :status
                 AND s.data_zgody IS NOT NULL
                 AND u.status_konta = :konto',
                [
                    'wlasciciel' => $wlascicielId,
                    'odbiorca' => $odbiorcaId,
                    'status' => Udostepnienie::AKTYWNA,
                    'konto' => 'aktywne'
                ]
            );
    }

    public function pobierzWyniki(
        int $wlascicielId,
        int $odbiorcaId,
        string $rodzaj
    ): array {
        $tabela = match ($rodzaj) {
            'cisnienie' => 'pomiar_cisnienia',
            'tetno' => 'pomiar_tetna',
            default => throw new \InvalidArgumentException(
                'Nieprawidłowy rodzaj pomiaru.'
            )
        };

        $kolumny = $rodzaj === 'cisnienie'
            ? 'p.cisnienie_skurczowe, p.cisnienie_rozkurczowe'
            : 'p.tetno';

        return $this->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                "SELECT p.data_pomiaru, $kolumny
                 FROM $tabela p
                 WHERE p.uzytkownik_id = :wlasciciel
                 AND EXISTS (
                     SELECT 1
                     FROM udostepnienie s
                     JOIN uzytkownik u
                         ON u.id = s.wlasciciel_id
                     WHERE s.wlasciciel_id = p.uzytkownik_id
                     AND s.odbiorca_id = :odbiorca
                     AND s.status_zgody = :status
                     AND s.data_zgody IS NOT NULL
                     AND u.status_konta = :konto
                 )
                 ORDER BY p.data_pomiaru DESC",
                [
                    'wlasciciel' => $wlascicielId,
                    'odbiorca' => $odbiorcaId,
                    'status' => Udostepnienie::AKTYWNA,
                    'konto' => 'aktywne'
                ]
            );
    }
}
