<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class EksportPomiarowTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private array $userIds = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertStringEndsWith('_test', $this->db->getDatabase());
    }

    protected function tearDown(): void
    {
        foreach ($this->userIds as $id) {
            $this->db->delete('pomiar_cisnienia', ['uzytkownik_id' => $id]);
            $this->db->delete('pomiar_tetna', ['uzytkownik_id' => $id]);
            $this->db->delete('uzytkownik', ['id' => $id]);
        }

        parent::tearDown();
    }

    public function testEksportCisnieniaZawieraWylaczniePomiaryWlasciciela(): void
    {
        $wlasciciel = $this->utworzUzytkownika();
        $inny = $this->utworzUzytkownika();
        $this->dodajCisnienie($wlasciciel, '2026-11-12 22:00:00', 128, 84);
        $this->dodajCisnienie($wlasciciel, '2026-11-12 08:15:00', 119, 76);
        $this->dodajCisnienie($inny, '2026-11-12 09:00:00', 166, 105);

        $this->client->loginUser($wlasciciel);
        $this->client->request('GET', '/pomiary/cisnienie/eksport.csv');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertResponseHeaderSame(
            'Content-Disposition',
            'attachment; filename=pomiary-cisnienia-'.DanePomiaru::teraz()->format('Y-m-d').'.csv',
        );
        self::assertSame(
            "data;godzina;skurczowe_mmhg;rozkurczowe_mmhg\r\n2026-11-12;08:15:00;119;76\r\n2026-11-12;22:00:00;128;84\r\n",
            $this->client->getInternalResponse()->getContent(),
        );
    }

    public function testEksportTetnaZawieraWylaczniePomiaryWlasciciela(): void
    {
        $wlasciciel = $this->utworzUzytkownika();
        $inny = $this->utworzUzytkownika();
        $this->dodajTetno($wlasciciel, '2026-11-12 08:15:00', 72);
        $this->dodajTetno($inny, '2026-11-12 09:00:00', 105);

        $this->client->loginUser($wlasciciel);
        $this->client->request('GET', '/pomiary/tetno/eksport.csv');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame(
            'Content-Disposition',
            'attachment; filename=pomiary-tetna-'.DanePomiaru::teraz()->format('Y-m-d').'.csv',
        );
        self::assertSame("data;godzina;tetno_uderzenia_min\r\n2026-11-12;08:15:00;72\r\n", $this->client->getInternalResponse()->getContent());
    }

    public function testFormularzEksportuOgraniczaZakresDoKoncaWybranegoDnia(): void
    {
        $user = $this->utworzUzytkownika();
        $this->dodajTetno($user, '2026-11-11 23:59:59', 66);
        $this->dodajTetno($user, '2026-11-12 00:00:00', 72);
        $this->dodajTetno($user, '2026-11-12 23:59:59', 81);
        $this->dodajTetno($user, '2026-11-13 00:00:00', 92);

        $this->client->loginUser($user);
        $this->client->request('GET', '/pomiary/tetno/eksport');
        $this->client->submitForm('Pobierz CSV', ['od' => '2026-11-12', 'do' => '2026-11-12'], 'GET');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame(
            'Content-Disposition',
            'attachment; filename=pomiary-tetna-'.DanePomiaru::teraz()->format('Y-m-d').'-od-2026-11-12-do-2026-11-12.csv',
        );
        self::assertSame(
            "data;godzina;tetno_uderzenia_min\r\n2026-11-12;00:00:00;72\r\n2026-11-12;23:59:59;81\r\n",
            $this->client->getInternalResponse()->getContent(),
        );
    }

    public function testNazwaPlikuUwzgledniaJednostronneZakresy(): void
    {
        $user = $this->utworzUzytkownika();
        $this->dodajCisnienie($user, '2026-11-12 08:15:00', 119, 76);
        $this->client->loginUser($user);

        foreach (['od', 'do'] as $granica) {
            $this->client->request('GET', '/pomiary/cisnienie/eksport.csv?'.$granica.'=2026-11-12');

            self::assertResponseIsSuccessful();
            $nazwa = 'pomiary-cisnienia-'.DanePomiaru::teraz()->format('Y-m-d').'-'.$granica.'-2026-11-12.csv';
            self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename='.$nazwa);
        }
    }

    public function testNieprawidlowyZakresPrzywracaFormularzZKomunikatem(): void
    {
        $this->client->loginUser($this->utworzUzytkownika());
        $this->client->request('GET', '/pomiary/cisnienie/eksport.csv?od=2026-11-13&do=2026-11-12');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj prawidłowy zakres dat.');
        self::assertInputValueSame('od', '2026-11-13');
        self::assertInputValueSame('do', '2026-11-12');
        self::assertResponseNotHasHeader('Content-Disposition');
    }

    public function testPustyZakresPokazujeKomunikatZamiastPliku(): void
    {
        $user = $this->utworzUzytkownika();
        $this->dodajCisnienie($user, '2026-11-12 08:15:00', 119, 76);
        $this->dodajTetno($user, '2026-11-12 08:15:00', 72);
        $this->client->loginUser($user);

        foreach (['cisnienie', 'tetno'] as $kind) {
            $this->client->request('GET', '/pomiary/'.$kind.'/eksport.csv?od=2026-11-13&do=2026-11-14');

            self::assertResponseIsSuccessful();
            self::assertResponseNotHasHeader('Content-Disposition');
            self::assertSelectorTextContains('[role="status"]', 'Brak pomiarów do eksportu w wybranym zakresie dat.');
            self::assertInputValueSame('od', '2026-11-13');
            self::assertInputValueSame('do', '2026-11-14');
        }
    }

    private function utworzUzytkownika(): Uzytkownik
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new Uzytkownik())
            ->setEmail('eksport-'.bin2hex(random_bytes(6)).'@example.test')
            ->setImie('Test')
            ->setNazwisko('')
            ->setRola('ROLE_USER')
            ->setStatusKonta('aktywne');
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Test-Eksport-2026'));
        $em->persist($user);
        $em->flush();
        $this->userIds[] = $user->getId();

        return $user;
    }

    private function dodajCisnienie(Uzytkownik $user, string $czas, int $skurczowe, int $rozkurczowe): void
    {
        $this->db->insert('pomiar_cisnienia', [
            'uzytkownik_id' => $user->getId(),
            'data_pomiaru' => $czas,
            'cisnienie_skurczowe' => $skurczowe,
            'cisnienie_rozkurczowe' => $rozkurczowe,
        ]);
    }

    private function dodajTetno(Uzytkownik $user, string $czas, int $tetno): void
    {
        $this->db->insert('pomiar_tetna', [
            'uzytkownik_id' => $user->getId(),
            'data_pomiaru' => $czas,
            'tetno' => $tetno,
        ]);
    }
}
