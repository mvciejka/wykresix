<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class WykresStronaTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertStringEndsWith('_test', $connection->getDatabase(), 'Tests must use a separate database.');
        foreach (['pomiar_cisnienia', 'pomiar_tetna', 'przypomnienie', 'udostepnienie', 'uzytkownik'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    public function testWykresPokazujeZapisaneWartosciChronologicznie(): void
    {
        $user = $this->createUser('wykres-tetna@example.com');
        $other = $this->createUser('cudze-tetno@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 72, 'data_pomiaru' => '2026-11-12 10:00:00']);
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 90, 'data_pomiaru' => '2026-11-10 18:30:00']);
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 68, 'data_pomiaru' => '2026-11-11 09:00:00']);
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $other->getId(), 'tetno' => 141, 'data_pomiaru' => '2026-11-11 12:00:00']);

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres');

        self::assertResponseIsSuccessful();
        $values = $crawler->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno'));
        $times = $crawler->filter('[data-czas]')->each(static fn ($node) => $node->attr('data-czas'));
        self::assertSame(['90', '68', '72'], $values);
        self::assertSame(['2026-11-10T18:30:00', '2026-11-11T09:00:00', '2026-11-12T10:00:00'], $times);
        self::assertSelectorTextContains('.point-value', '90');
        self::assertLessThan(
            (float) $crawler->filter('[data-tetno="68"]')->attr('cy'),
            (float) $crawler->filter('[data-tetno="90"]')->attr('cy'),
        );
        self::assertStringNotContainsString('141', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Brak danych w wybranym zakresie dat.', (string) $this->client->getResponse()->getContent());
    }

    public function testPustyZakresDatInformujeOBrakuDanych(): void
    {
        $user = $this->createUser('wykres-pusty@example.com');
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->insert('pomiar_tetna', [
            'uzytkownik_id' => $user->getId(),
            'tetno' => 72,
            'data_pomiaru' => '2026-11-12 10:00:00',
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/pomiary/tetno/wykres?od=2020-01-01&do=2020-01-02');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Brak danych w wybranym zakresie dat.');
        self::assertSelectorNotExists('[data-tetno]');
        self::assertStringNotContainsString('>72<', (string) $this->client->getResponse()->getContent());
    }

    public function testDzienZakresuUwzgledniaPomiaryDoPolnocy(): void
    {
        $user = $this->createUser('wykres-dzien@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 77, 'data_pomiaru' => '2026-11-12 23:00:00']);
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 81, 'data_pomiaru' => '2026-11-13 00:30:00']);

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?od=2026-11-12&do=2026-11-12');

        self::assertResponseIsSuccessful();
        self::assertSame(['77'], $crawler->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
    }

    public function testPrzyciskiWidokuPokazujaDzienTydzienIMiesiac(): void
    {
        $user = $this->createUser('wykres-widok@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ([
            ['2026-10-31 12:00:00', 40],
            ['2026-11-08 12:00:00', 55],
            ['2026-11-09 12:00:00', 60],
            ['2026-11-12 10:00:00', 72],
            ['2026-11-15 12:00:00', 64],
            ['2026-11-16 12:00:00', 99],
            ['2026-12-01 12:00:00', 41],
        ] as [$czas, $tetno]) {
            $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => $tetno, 'data_pomiaru' => $czas]);
        }

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?widok=dzien&dzien=2026-12-01"]');
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?widok=tydzien&dzien=2026-12-01"]');
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?widok=miesiac&dzien=2026-12-01"]');

        $this->client->click($crawler->selectLink('Dzień')->link());
        self::assertResponseIsSuccessful();
        self::assertSame(['41'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
        self::assertSelectorTextContains('[aria-current="true"]', 'Dzień');

        self::assertSame(['72'], $this->wartosciPoWejsciu('/pomiary/tetno/wykres?widok=dzien&dzien=2026-11-12'));
        self::assertSame(['60', '72', '64'], $this->wartosciPoWejsciu('/pomiary/tetno/wykres?widok=tydzien&dzien=2026-11-12'));
        self::assertSame(['55', '60', '72', '64', '99'], $this->wartosciPoWejsciu('/pomiary/tetno/wykres?widok=miesiac&dzien=2026-11-12'));
        self::assertSelectorTextContains('[aria-current="true"]', 'Miesiąc');
    }

    /**
     * @return list<string|null>
     */
    private function wartosciPoWejsciu(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno'));
    }

    public function testStrzalkiPrzesuwajaWidokODzienTydzienLubMiesiac(): void
    {
        $user = $this->createUser('wykres-przesuniecie@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ([
            ['2026-10-31 12:00:00', 40],
            ['2026-11-08 12:00:00', 55],
            ['2026-11-09 12:00:00', 60],
            ['2026-11-12 10:00:00', 72],
            ['2026-11-15 12:00:00', 64],
            ['2026-11-16 12:00:00', 99],
            ['2026-12-01 12:00:00', 41],
        ] as [$czas, $tetno]) {
            $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => $tetno, 'data_pomiaru' => $czas]);
        }

        $this->client->loginUser($user);
        $this->client->request('GET', '/pomiary/tetno/wykres');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.shift-button.is-disabled');
        self::assertSelectorNotExists('a.shift-button');

        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?widok=dzien&dzien=2026-11-09');
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?widok=dzien&dzien=2026-11-08"][aria-label="Poprzedni dzień"]');
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?widok=dzien&dzien=2026-11-10"][aria-label="Następny dzień"]');
        $this->client->click($crawler->selectLink('Wstecz')->link());
        self::assertSame(['55'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));

        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?widok=tydzien&dzien=2026-11-12');
        $this->client->click($crawler->selectLink('Dalej')->link());
        self::assertSame(['99'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));

        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?widok=miesiac&dzien=2026-11-12');
        $this->client->click($crawler->selectLink('Wstecz')->link());
        self::assertSame(['40'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
        $this->client->click($this->client->getCrawler()->selectLink('Dalej')->link());
        self::assertSame(['55', '60', '72', '64', '99'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
    }

    public function testWlasnyZakresPrzesuwaSieOTyleSamoDni(): void
    {
        $user = $this->createUser('wykres-zakres@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ([
            ['2026-11-08 12:00:00', 55],
            ['2026-11-09 12:00:00', 60],
            ['2026-11-12 10:00:00', 72],
            ['2026-11-15 12:00:00', 64],
            ['2026-11-16 12:00:00', 99],
        ] as [$czas, $tetno]) {
            $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => $tetno, 'data_pomiaru' => $czas]);
        }

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?od=2026-11-09&do=2026-11-15');

        self::assertResponseIsSuccessful();
        self::assertSame(['60', '72', '64'], $crawler->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?od=2026-11-02&do=2026-11-08"][aria-label="Poprzedni zakres"]');
        self::assertSelectorExists('a[href="/pomiary/tetno/wykres?od=2026-11-16&do=2026-11-22"][aria-label="Następny zakres"]');

        $this->client->click($crawler->selectLink('Dalej')->link());
        self::assertSame(['99'], $this->client->getCrawler()->filter('[data-tetno]')->each(static fn ($node) => $node->attr('data-tetno')));
        self::assertInputValueSame('od', '2026-11-16');
        self::assertInputValueSame('do', '2026-11-22');

        $this->client->click($this->client->getCrawler()->selectLink('Wstecz')->link());
        self::assertInputValueSame('od', '2026-11-09');
        self::assertInputValueSame('do', '2026-11-15');
    }

    public function testNiepoprawnyZakresNiePokazujePomiarow(): void
    {
        $user = $this->createUser('wykres-blad@example.com');
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->insert('pomiar_tetna', [
            'uzytkownik_id' => $user->getId(),
            'tetno' => 72,
            'data_pomiaru' => '2026-11-12 10:00:00',
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/pomiary/tetno/wykres?od=2026-12-12&do=2026-11-01');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Podaj prawidłowy zakres dat.');
        self::assertSelectorNotExists('[data-tetno]');
    }

    public function testFiltrCisnieniaZachowujeSerieIReferencjeOrazPokazujeTylkoWlasnePomiary(): void
    {
        $user = $this->createUser('wykres-cisnienia@example.com');
        $other = $this->createUser('cudze-cisnienie@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ([
            [$user, '2026-11-12 10:00:00', 125, 79],
            [$user, '2026-11-13 10:00:00', 131, 84],
            [$other, '2026-11-13 11:00:00', 159, 99],
        ] as [$owner, $date, $systolic, $diastolic]) {
            $connection->insert('pomiar_cisnienia', [
                'uzytkownik_id' => $owner->getId(),
                'cisnienie_skurczowe' => $systolic,
                'cisnienie_rozkurczowe' => $diastolic,
                'data_pomiaru' => $date,
            ]);
        }

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/cisnienie/wykres?ref_systolic=160&ref_diastolic=75&ukryte=diastolic,ref_systolic');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-toggle="systolic"][aria-pressed="true"]');
        self::assertSelectorExists('[data-toggle="ref_systolic"][aria-pressed="false"]');
        self::assertSelectorExists('[data-series="ref_systolic"].is-hidden [data-reference="120"]');
        self::assertSelectorExists('[data-toggle="diastolic"][aria-pressed="false"]');
        self::assertSelectorExists('[data-series="diastolic"].is-hidden');
        self::assertSelectorExists('[data-series="ref_diastolic"]:not(.is-hidden) [data-reference="80"]');
        self::assertSelectorNotExists('[data-reference="160"], [name^="ref_"]');
        self::assertSelectorTextContains('.chart-legend', 'Wartość referencyjna 120 mmHg');
        self::assertCount(2, $crawler->filter('[data-series="systolic"] circle'));

        $this->client->submit($crawler->selectButton('Pokaż zakres')->form([
            'od' => '2026-11-13',
            'do' => '2026-11-13',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-series="systolic"] circle[data-czas="2026-11-13T10:00:00"]');
        self::assertCount(1, $this->client->getCrawler()->filter('[data-series="systolic"] circle'));
        self::assertSelectorExists('[data-series="ref_systolic"].is-hidden [data-reference="120"]');
        self::assertSelectorExists('[data-toggle="diastolic"][aria-pressed="false"]');
        self::assertSelectorExists('[data-series="ref_diastolic"]:not(.is-hidden) [data-reference="80"]');

        $this->client->clickLink('Wstecz');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-series="systolic"] circle[data-czas="2026-11-12T10:00:00"]');
        self::assertSelectorExists('[data-series="diastolic"].is-hidden');
        self::assertSelectorExists('[data-series="ref_diastolic"]:not(.is-hidden) [data-reference="80"]');

        $this->client->clickLink('Rok');

        self::assertResponseIsSuccessful();
        self::assertInputValueSame('od', '2026-01-01');
        self::assertInputValueSame('do', '2026-12-31');
        self::assertCount(2, $this->client->getCrawler()->filter('[data-series="systolic"] circle'));

        $this->client->click($this->client->getCrawler()->filter('.chart-profiles a[href*="profil=starszy"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.chart-profiles a[aria-current="true"]', 'Osoba starsza');
        self::assertSelectorExists('.view-button[aria-current="true"][href*="widok=rok"]');
        self::assertSelectorExists('[data-series="ref_systolic"].is-hidden [data-reference="125"]');
        self::assertSelectorTextContains('[data-series="ref_systolic"] .reference-value', '125');
        self::assertSelectorExists('[data-series="ref_diastolic"]:not(.is-hidden) [data-reference="85"]');
        self::assertSelectorTextContains('[data-series="ref_diastolic"] .reference-value', '85');

        $this->client->submit($this->client->getCrawler()->selectButton('Pokaż zakres')->form([
            'od' => '2026-11-12',
            'do' => '2026-11-12',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-series="ref_systolic"].is-hidden [data-reference="125"]');
        self::assertSelectorExists('[data-series="ref_diastolic"]:not(.is-hidden) [data-reference="85"]');
    }

    public function testOsPozostajeWidocznaPoUkryciuWszystkichSerii(): void
    {
        $user = $this->createUser('wykres-referencja@example.com');
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->insert('pomiar_tetna', [
            'uzytkownik_id' => $user->getId(),
            'tetno' => 72,
            'data_pomiaru' => '2026-11-12 10:00:00',
        ]);

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pomiary/tetno/wykres?ref_pulse=130&ukryte=pulse');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#chart-plot:not([hidden]) svg .grid');
        self::assertSelectorExists('[data-series="pulse"].is-hidden');
        self::assertSelectorExists('[data-no-visible-series]:not([hidden])');
        $y = (float) $crawler->filter('line[data-reference="75"]')->attr('y1');
        self::assertGreaterThanOrEqual(62, $y);
        self::assertLessThan((float) $crawler->filter('[data-tetno="72"]')->attr('cy'), $y);

        $this->client->click($crawler->filter('.chart-profiles a[href*="profil=mlody"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.chart-profiles summary', 'Osoba młoda');
        self::assertSelectorExists('[data-series="ref_pulse"]:not(.is-hidden) [data-reference="70"]');
        self::assertSelectorNotExists('[data-reference="75"]');
    }

    private function createUser(string $email): Uzytkownik
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new Uzytkownik())
            ->setEmail($email)
            ->setImie('Anna')
            ->setNazwisko('')
            ->setRola('ROLE_USER')
            ->setStatusKonta('aktywne');
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Tetno-2026'));
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
