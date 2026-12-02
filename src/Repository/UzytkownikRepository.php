<?php

namespace App\Repository;

use App\Entity\Uzytkownik;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;

/**
 * @extends ServiceEntityRepository<Uzytkownik>
 */
class UzytkownikRepository extends ServiceEntityRepository implements UserLoaderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Uzytkownik::class);
    }

    public function loadUserByIdentifier(string $identifier): ?Uzytkownik
    {
        $email = Uzytkownik::normalizeEmail($identifier);
        if ($email === '') {
            return null;
        }

        return $this->createQueryBuilder('u')
            ->where('LOWER(TRIM(u.email)) = :email')
            ->setParameter('email', $email)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findForPasswordReset(string $hash): ?Uzytkownik
    {
        return $this->createQueryBuilder('u')
            ->where('u.resetTokenHash = :hash')
            ->andWhere('u.resetExpiresAt > :now')
            ->andWhere('u.status_konta = :status')
            ->setParameter('hash', $hash)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('status', 'aktywne')
            ->getQuery()->getOneOrNullResult();
    }

    public function consumePasswordReset(string $hash, string $passwordHash): bool
    {
        // The condition and update are atomic: a token can only be used once.
        return 1 === $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE uzytkownik SET haslo_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL WHERE reset_token_hash = ? AND reset_expires_at > ? AND status_konta = ?',
            [$passwordHash, $hash, (new \DateTimeImmutable())->format('Y-m-d H:i:s'), 'aktywne'],
        );
    }

//    /**
//     * @return Uzytkownik[] Returns an array of Uzytkownik objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('u.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Uzytkownik
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
