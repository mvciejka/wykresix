<?php

namespace App\Tests;

use App\Dane\PomiaryTetnaPrzyklad;
use App\Entity\Uzytkownik;
use App\Repository\UzytkownikRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DanePrzykladoweCommandTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertStringEndsWith('_test', $connection->getDatabase(), 'Tests must use a separate database.');
        foreach (['pomiar_cisnienia', 'pomiar_tetna', 'przypomnienie', 'udostepnienie', 'uzytkownik'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    public function testTworzyKontoIUzupelniaTetnoBezNadpisywaniaCudzychDanych(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();
        $inne = (new Uzytkownik())
            ->setEmail('inne@example.com')
            ->setImie('Inne')
            ->setNazwisko('')
            ->setRola('ROLE_USER')
            ->setStatusKonta('aktywne')
            ->setHasloHash('hash');
        $em->persist($inne);
        $em->flush();
        $connection->insert('pomiar_tetna', [
            'uzytkownik_id' => $inne->getId(),
            'tetno' => 141,
            'data_pomiaru' => '2026-11-12 12:00:00',
        ]);

        $rok = PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('today'));
        $oczekiwane = array_map(
            static fn (array $pomiar): array => [$pomiar['tetno'], $pomiar['data']->format('Y-m-d H:i:s')],
            PomiaryTetnaPrzyklad::pomiary($rok),
        );

        $pierwsze = $this->uruchom();
        $pierwsze->assertCommandIsSuccessful();
        self::assertStringContainsString(PomiaryTetnaPrzyklad::EMAIL, $pierwsze->getDisplay());
        self::assertStringContainsString(PomiaryTetnaPrzyklad::HASLO, $pierwsze->getDisplay());

        $uzytkownik = self::getContainer()->get(UzytkownikRepository::class)
            ->loadUserByIdentifier(PomiaryTetnaPrzyklad::EMAIL);
        self::assertNotNull($uzytkownik);
        self::assertSame('Test', $uzytkownik->getImie());
        self::assertSame('aktywne', $uzytkownik->getStatusKonta());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($uzytkownik, PomiaryTetnaPrzyklad::HASLO));
        self::assertSame($oczekiwane, $this->pomiaryKonta($uzytkownik->getId(), $rok));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM pomiar_tetna WHERE uzytkownik_id = ?', [$inne->getId()]));

        $connection->insert('pomiar_tetna', [
            'uzytkownik_id' => $uzytkownik->getId(),
            'tetno' => 59,
            'data_pomiaru' => sprintf('%d-10-15 08:00:00', $rok),
        ]);
        $this->uruchom()->assertCommandIsSuccessful();

        self::assertSame($oczekiwane, $this->pomiaryKonta($uzytkownik->getId(), $rok));
        self::assertSame(59, (int) $connection->fetchOne(
            'SELECT tetno FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru < ?',
            [$uzytkownik->getId(), sprintf('%d-11-01 00:00:00', $rok)],
        ));
        self::assertSame(141, (int) $connection->fetchOne('SELECT tetno FROM pomiar_tetna WHERE uzytkownik_id = ?', [$inne->getId()]));
    }

    private function uruchom(): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:dane-przykladowe'));
        $tester->execute([]);

        return $tester;
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    private function pomiaryKonta(int $uzytkownikId, int $rok): array
    {
        $wiersze = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllAssociative(
            'SELECT tetno, data_pomiaru FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ? ORDER BY data_pomiaru, id',
            [$uzytkownikId, sprintf('%d-11-01 00:00:00', $rok), sprintf('%d-12-31 23:59:59', $rok)],
        );

        return array_map(
            static fn (array $wiersz): array => [(int) $wiersz['tetno'], (string) $wiersz['data_pomiaru']],
            $wiersze,
        );
    }
}
