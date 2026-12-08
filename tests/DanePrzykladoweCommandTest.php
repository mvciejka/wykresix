<?php

namespace App\Tests;

use App\Dane\PomiaryPrzyklad;
use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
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

    public function testTworzyKontoIUzupelniaTetnoOrazCisnienieBezNadpisywaniaCudzychDanych(): void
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
            'data_pomiaru' => '2026-12-08 12:00:00',
        ]);
        $connection->insert('pomiar_cisnienia', [
            'uzytkownik_id' => $inne->getId(),
            'cisnienie_skurczowe' => 150,
            'cisnienie_rozkurczowe' => 95,
            'data_pomiaru' => '2026-12-08 12:00:00',
        ]);

        $teraz = DanePomiaru::teraz();
        $zakres = PomiaryPrzyklad::zakres($teraz);
        $zastepowany = PomiaryPrzyklad::zakresZastępowany($teraz);
        $pomiary = PomiaryPrzyklad::pomiary($teraz);
        $oczekiwaneTetno = array_map(
            static fn (array $pomiar): array => [$pomiar['tetno'], $pomiar['data']->format('Y-m-d H:i:s')],
            $pomiary,
        );
        $oczekiwaneCisnienie = array_map(
            static fn (array $pomiar): array => [$pomiar['skurczowe'], $pomiar['rozkurczowe'], $pomiar['data']->format('Y-m-d H:i:s')],
            $pomiary,
        );

        $pierwsze = $this->uruchom();
        $pierwsze->assertCommandIsSuccessful();
        self::assertStringContainsString(PomiaryPrzyklad::EMAIL, $pierwsze->getDisplay());
        self::assertStringContainsString(PomiaryPrzyklad::HASLO, $pierwsze->getDisplay());

        $uzytkownik = self::getContainer()->get(UzytkownikRepository::class)
            ->loadUserByIdentifier(PomiaryPrzyklad::EMAIL);
        self::assertNotNull($uzytkownik);
        self::assertSame('Test', $uzytkownik->getImie());
        self::assertSame('aktywne', $uzytkownik->getStatusKonta());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($uzytkownik, PomiaryPrzyklad::HASLO));
        self::assertSame($oczekiwaneTetno, $this->pomiaryTetna($uzytkownik->getId(), $zastepowany));
        self::assertSame($oczekiwaneCisnienie, $this->pomiaryCisnienia($uzytkownik->getId(), $zastepowany));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM pomiar_tetna WHERE uzytkownik_id = ?', [$inne->getId()]));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM pomiar_cisnienia WHERE uzytkownik_id = ?', [$inne->getId()]));

        $przed = $zakres['od']->modify('-1 day')->format('Y-m-d 08:00:00');
        $po = $zastepowany['do']->modify('+1 day')->format('Y-m-d 21:00:00');
        $connection->insert('pomiar_tetna', [
            'uzytkownik_id' => $uzytkownik->getId(),
            'tetno' => 59,
            'data_pomiaru' => $przed,
        ]);
        $connection->insert('pomiar_cisnienia', [
            'uzytkownik_id' => $uzytkownik->getId(),
            'cisnienie_skurczowe' => 119,
            'cisnienie_rozkurczowe' => 77,
            'data_pomiaru' => $po,
        ]);
        $this->uruchom()->assertCommandIsSuccessful();

        self::assertSame($oczekiwaneTetno, $this->pomiaryTetna($uzytkownik->getId(), $zastepowany));
        self::assertSame($oczekiwaneCisnienie, $this->pomiaryCisnienia($uzytkownik->getId(), $zastepowany));
        self::assertSame(59, (int) $connection->fetchOne(
            'SELECT tetno FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru < ?',
            [$uzytkownik->getId(), $zastepowany['od']->format('Y-m-d H:i:s')],
        ));
        self::assertSame(119, (int) $connection->fetchOne(
            'SELECT cisnienie_skurczowe FROM pomiar_cisnienia WHERE uzytkownik_id = ? AND data_pomiaru > ?',
            [$uzytkownik->getId(), $zastepowany['do']->format('Y-m-d H:i:s')],
        ));
        self::assertSame(141, (int) $connection->fetchOne('SELECT tetno FROM pomiar_tetna WHERE uzytkownik_id = ?', [$inne->getId()]));
        self::assertSame(95, (int) $connection->fetchOne('SELECT cisnienie_rozkurczowe FROM pomiar_cisnienia WHERE uzytkownik_id = ?', [$inne->getId()]));
    }

    private function uruchom(): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:dane-przykladowe'));
        $tester->execute([]);

        return $tester;
    }

    /**
     * @param array{od: \DateTimeImmutable, do: \DateTimeImmutable} $zakres
     *
     * @return list<array{0: int, 1: string}>
     */
    private function pomiaryTetna(int $uzytkownikId, array $zakres): array
    {
        $wiersze = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllAssociative(
            'SELECT tetno, data_pomiaru FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ? ORDER BY data_pomiaru, id',
            [$uzytkownikId, $zakres['od']->format('Y-m-d 00:00:00'), $zakres['do']->format('Y-m-d 23:59:59')],
        );

        return array_map(
            static fn (array $wiersz): array => [(int) $wiersz['tetno'], (string) $wiersz['data_pomiaru']],
            $wiersze,
        );
    }

    /**
     * @param array{od: \DateTimeImmutable, do: \DateTimeImmutable} $zakres
     *
     * @return list<array{0: int, 1: int, 2: string}>
     */
    private function pomiaryCisnienia(int $uzytkownikId, array $zakres): array
    {
        $wiersze = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllAssociative(
            'SELECT cisnienie_skurczowe, cisnienie_rozkurczowe, data_pomiaru FROM pomiar_cisnienia WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ? ORDER BY data_pomiaru, id',
            [$uzytkownikId, $zakres['od']->format('Y-m-d 00:00:00'), $zakres['do']->format('Y-m-d 23:59:59')],
        );

        return array_map(
            static fn (array $wiersz): array => [(int) $wiersz['cisnienie_skurczowe'], (int) $wiersz['cisnienie_rozkurczowe'], (string) $wiersz['data_pomiaru']],
            $wiersze,
        );
    }
}
