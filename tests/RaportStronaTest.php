<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RaportStronaTest extends WebTestCase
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

    public function testStronaGlownaProwadziDoFormularzaRaportu(): void
    {
        $this->client->loginUser($this->utworzUzytkownika('Anna', 'Kowalska'));
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a.report-button[href="/raport"]');
        self::assertSelectorTextContains('a.report-button', 'Generuj raport');

        $this->client->clickLink('Generuj raport');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Generuj raport');
        self::assertSelectorExists('form[action="/raport"]');
        self::assertSelectorTextContains('button', 'Wygeneruj');
        self::assertStringNotContainsString('Wybierz zakres dat i serie', $this->client->getResponse()->getContent());
        self::assertInputValueSame('od', '');
        self::assertInputValueSame('do', '');
        self::assertSelectorExists('label.series-choice input[name="serie[]"][value="systolic"][checked] + span');
        self::assertSelectorExists('input[name="serie[]"][value="diastolic"][checked]');
        self::assertSelectorExists('input[name="serie[]"][value="pulse"][checked]');
        self::assertSelectorExists('input[name="referencje"][value="1"][checked]');
        self::assertSelectorNotExists('.report-preview');
    }

    public function testPdfDzieliCisnienieITetnoOrazPomijaCudzePomiary(): void
    {
        $wlasciciel = $this->utworzUzytkownika('Anna', 'Kowalska');
        $inny = $this->utworzUzytkownika('Inny', 'Uzytkownik');
        $this->dodajCisnienie($wlasciciel, '2026-11-11 23:59:59', 111, 70);
        $this->dodajCisnienie($wlasciciel, '2026-11-12 08:15:00', 119, 76);
        $this->dodajCisnienie($wlasciciel, '2026-11-12 22:00:00', 128, 84);
        $this->dodajCisnienie($wlasciciel, '2026-11-13 00:00:00', 141, 91);
        $this->dodajCisnienie($inny, '2026-11-12 09:00:00', 166, 105);
        $this->dodajTetno($wlasciciel, '2026-11-12 08:20:00', 72);
        $this->dodajTetno($wlasciciel, '2026-11-13 08:20:00', 99);
        $this->dodajTetno($inny, '2026-11-12 09:00:00', 150);

        $this->client->loginUser($wlasciciel);
        $this->client->request('GET', '/raport.pdf?referencje=1&od=2026-11-12&do=2026-11-12&serie[]=systolic&serie[]=diastolic&serie[]=pulse');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame(
            'Content-Disposition',
            'attachment; filename=raport-pomiarow-'.DanePomiaru::teraz()->format('Y-m-d').'-od-2026-11-12-do-2026-11-12.pdf',
        );
        $tekst = $this->tekstPdf($this->client->getInternalResponse()->getContent());
        self::assertStringContainsString('Raport', $tekst);
        self::assertStringContainsString('119', $tekst);
        self::assertStringContainsString('76', $tekst);
        self::assertStringContainsString('72', $tekst);
        self::assertStringContainsString('08:15', $tekst);
        self::assertStringContainsString('22:00', $tekst);
        self::assertStringNotContainsString('166', $tekst);
        self::assertStringNotContainsString('150', $tekst);
    }

    public function testDokumentPdfMaDwaRaportyZWykresemILista(): void
    {
        $raport = \App\Pomiary\RaportPomiarow::utworz(
            (new Uzytkownik())->setImie('Anna')->setNazwisko('Kowalska')->setReferencjaSkurczowa(120)->setReferencjaRozkurczowa(80)->setReferencjaTetna(75),
            \App\Wykres\ZakresDat::zPol('2026-11-12', '2026-11-12'),
            ['systolic', 'diastolic', 'pulse'],
            [(new \App\Entity\PomiarCisnienia())->setId(1)->setDataPomiaru(new \DateTime('2026-11-12 08:15:00'))->setCisnienieSkurczowe(119)->setCisnienieRozkurczowe(76)],
            [(new \App\Entity\PomiarTetna())->setId(1)->setDataPomiaru(new \DateTime('2026-11-12 08:20:00'))->setTetno(72)],
            new \DateTimeImmutable('2026-12-10 21:40:00'),
            true,
        );
        $html = self::getContainer()->get('twig')->render('raport/pdf.html.twig', ['raport' => $raport]);

        self::assertStringContainsString('Raport ciśnienia krwi', $html);
        self::assertStringContainsString('Raport tętna', $html);
        self::assertStringContainsString('Zakres dat: Od 12.11.2026 do 12.11.2026', $html);
        self::assertStringContainsString('Wartości referencyjne:', $html);
        self::assertStringContainsString('data:image/svg+xml;base64,', $html);
        self::assertStringContainsString('page-break-after: always', $html);
        self::assertLessThan(strpos($html, 'Raport tętna'), strpos($html, 'Raport ciśnienia krwi'));
        self::assertStringContainsString('width: 100%', $html);
        self::assertLessThan(strpos($html, '<h2>Pomiary</h2>'), strpos($html, '<img'));
    }

    public function testWygenerowaniePokazujePodgladBezPobierania(): void
    {
        $user = $this->utworzUzytkownika('Anna', 'Kowalska');
        $this->dodajCisnienie($user, '2026-11-12 08:15:00', 119, 76);
        $this->dodajTetno($user, '2026-11-12 08:20:00', 72);
        $this->client->loginUser($user);
        $this->client->request('GET', '/raport?generuj=1&referencje=1&od=2026-11-12&do=2026-11-12&serie[]=systolic&serie[]=diastolic&serie[]=pulse');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('Content-Disposition');
        self::assertSelectorTextContains('h1', 'Raport');
        self::assertSelectorTextContains('.report-preview', 'Raport ciśnienia krwi');
        self::assertSelectorTextContains('.report-preview', 'Raport tętna');
        self::assertSelectorTextContains('.report-preview', 'Zakres dat: Od 12.11.2026 do 12.11.2026');
        self::assertSelectorTextContains('.report-preview', 'Średnia');
        self::assertSelectorTextContains('.report-preview', 'Mediana');
        self::assertSelectorTextContains('.report-preview', 'Powyżej referencji');
        self::assertSelectorTextContains('.report-preview', '119');
        self::assertSelectorTextContains('.report-preview', '72');
        self::assertSelectorExists('.report-chart svg');
        self::assertSelectorExists('details.report-details:not([open])');
        self::assertSelectorTextContains('details.report-details summary', 'Pomiary');
        self::assertSelectorTextContains('a.report-button', 'Pobierz');
        self::assertSelectorTextContains('a.button-secondary', 'Zamknij');
        $pobranie = $this->client->getCrawler()->filter('a.report-button')->attr('href');
        self::assertStringStartsWith('/raport.pdf?', $pobranie);
        self::assertStringNotContainsString('generuj', $pobranie);

        $this->client->clickLink('Zamknij');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/raport"]');
        self::assertSelectorNotExists('.report-preview');
        self::assertInputValueSame('od', '2026-11-12');
        self::assertInputValueSame('do', '2026-11-12');
        self::assertSelectorTextContains('button', 'Wygeneruj');
    }

    public function testBrakDatyBlokujeGenerowanieIPobranie(): void
    {
        $user = $this->utworzUzytkownika('Anna', 'Kowalska');
        $this->dodajTetno($user, '2026-11-12 08:15:00', 72);
        $this->client->loginUser($user);

        $this->client->request('GET', '/raport?generuj=1&serie[]=pulse');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorNotExists('.report-preview');
        self::assertSelectorTextContains('[data-error-for="od"]', 'Podaj datę początkową.');
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj datę końcową.');

        $this->client->request('GET', '/raport?generuj=1&od=2026-11-12&serie[]=pulse');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj datę końcową.');
        self::assertSelectorExists('[data-error-for="od"][hidden]');

        $this->client->request('GET', '/raport.pdf?od=2026-11-13&serie[]=pulse');
        self::assertResponseStatusCodeSame(422);
        self::assertResponseNotHasHeader('Content-Disposition');
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj datę końcową.');
        self::assertStringNotContainsString('%PDF', $this->client->getResponse()->getContent());
    }

    public function testNieprawidlowyPdfZostawiaFormularz(): void
    {
        $this->client->loginUser($this->utworzUzytkownika('Anna', 'Kowalska'));
        $this->client->request('GET', '/raport.pdf?od=2026-11-13&do=2026-11-12&serie[]=pulse');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj prawidłowy zakres dat.');
        self::assertResponseNotHasHeader('Content-Disposition');
        self::assertStringNotContainsString('%PDF', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/raport.pdf?od=2026-11-12&do=2026-11-12');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="serie"]', 'Wybierz co najmniej jedną serię pomiarów.');
    }

    private function tekstPdf(string $pdf): string
    {
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $dopasowania) < 1) {
            return '';
        }

        $zlozony = '';
        foreach ($dopasowania[1] as $strumien) {
            $zdekodowany = @gzuncompress($strumien);
            if (!is_string($zdekodowany)) {
                $zdekodowany = @gzinflate($strumien);
            }
            if (is_string($zdekodowany)) {
                $zlozony .= $zdekodowany;
            }
        }
        if (preg_match_all('/\((?:\\\\\)|[^)])*\)/', $zlozony, $fragmenty) < 1) {
            return '';
        }

        $wynik = '';
        foreach ($fragmenty[0] as $fragment) {
            $wynik .= str_replace("\x00", '', substr($fragment, 1, -1));
        }

        return $wynik;
    }

    public function testGoscJestPrzekierowanyDoLogowania(): void
    {
        $this->client->request('GET', '/raport');
        self::assertResponseRedirects('/logowanie');

        $this->client->request('GET', '/raport.pdf');
        self::assertResponseRedirects('/logowanie');
    }

    private function utworzUzytkownika(string $imie, string $nazwisko): Uzytkownik
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new Uzytkownik())
            ->setEmail('raport-'.bin2hex(random_bytes(6)).'@example.test')
            ->setImie($imie)
            ->setNazwisko($nazwisko)
            ->setRola('ROLE_USER')
            ->setStatusKonta('aktywne');
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Test-Raport-2026'));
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
