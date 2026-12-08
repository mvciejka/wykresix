<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PomiaryStronaTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private ?int $userId = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $em->getConnection();
        self::assertStringEndsWith('_test', $this->db->getDatabase());
        $user = (new Uzytkownik())->setEmail('pomiary-'.bin2hex(random_bytes(6)).'@example.test')
            ->setImie('Test')->setNazwisko('')->setRola('ROLE_USER')->setStatusKonta('aktywne');
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Test-Pomiary-2026'));
        $em->persist($user);
        $em->flush();
        $this->userId = $user->getId();
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            $this->db->delete('pomiar_cisnienia', ['uzytkownik_id' => $this->userId]);
            $this->db->delete('pomiar_tetna', ['uzytkownik_id' => $this->userId]);
            $this->db->delete('uzytkownik', ['id' => $this->userId]);
        }
        parent::tearDown();
    }

    public function testCisnienieWalidujeZapisOrazOdswiezaHistorieIWykres(): void
    {
        $chart = '/pomiary/cisnienie/wykres?od=2020-06-11&do=2020-06-11';
        $this->client->request('GET', '/pomiary/cisnienie/dodaj');
        $this->client->submitForm('Dodaj pomiar', [
            'systolic' => '70',
            'diastolic' => '90',
            'measured_date' => '2020-06-11',
            'measured_time' => '09:15',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="systolic"]', 'Ciśnienie skurczowe musi być wyższe od rozkurczowego.');
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM pomiar_cisnienia WHERE uzytkownik_id = ?', [$this->userId]));

        $this->client->submitForm('Dodaj pomiar', [
            'systolic' => '124',
            'diastolic' => '79',
            'measured_date' => '2020-06-11',
            'measured_time' => '09:15',
        ]);
        self::assertResponseRedirects('/pomiary/cisnienie/edycja', 303);
        $this->client->followRedirect();
        self::assertInputValueSame('systolic', '124');
        self::assertInputValueSame('diastolic', '79');
        self::assertSelectorExists('[data-confirm] button.small-button');
        self::assertSelectorExists('[data-confirm] button.delete-button');
        $this->client->request('GET', $chart);
        self::assertSelectorTextContains('[data-series="systolic"] circle title', '124 mmHg');

        $this->client->request('GET', '/pomiary/cisnienie/edycja');
        self::assertInputValueSame('measured_at', '2020-06-11T09:15');
        $this->client->submitForm('Zapisz zmiany', ['measured_at' => '2099-01-01T10:00']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-error-for="measured_at"]', 'nie mogą przypadać w przyszłości');
        $this->client->submitForm('Zapisz zmiany', ['systolic' => '138', 'diastolic' => '84', 'measured_at' => '2020-06-11T09:15']);
        self::assertResponseRedirects('/pomiary/cisnienie/edycja', 303);
        $this->client->followRedirect();
        self::assertInputValueSame('diastolic', '84');
        $this->client->request('GET', $chart);
        self::assertSelectorTextContains('[data-series="systolic"] circle title', '138 mmHg');
        self::assertSelectorTextContains('[data-series="diastolic"] circle title', '84 mmHg');

        $this->client->request('GET', '/pomiary/cisnienie/edycja');
        $this->client->submitForm('Usuń pomiar');
        self::assertResponseRedirects('/pomiary/cisnienie/edycja', 303);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.reading');
        $this->client->request('GET', $chart);
        self::assertSelectorTextContains('.chart-empty', 'Brak danych w wybranym zakresie dat.');
    }

    public function testFiltryCisnieniaLaczaObieWartosciIDatyWHistoriiIWykresie(): void
    {
        foreach ([
            ['2020-06-10 09:00:00', 125, 80],
            ['2020-06-11 09:00:00', 135, 80],
            ['2020-06-12 09:00:00', 135, 92],
            ['2020-06-13 09:00:00', 135, 80],
        ] as [$date, $systolic, $diastolic]) {
            $this->db->insert('pomiar_cisnienia', [
                'uzytkownik_id' => $this->userId,
                'data_pomiaru' => $date,
                'cisnienie_skurczowe' => $systolic,
                'cisnienie_rozkurczowe' => $diastolic,
            ]);
        }

        $this->client->request('GET', '/pomiary/cisnienie/edycja');
        $this->client->submitForm('Zastosuj filtry', [
            'od' => '2020-06-10', 'do' => '2020-06-12',
            'systolic_min' => '130', 'diastolic_max' => '85',
        ], 'GET');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->client->getCrawler()->filter('.reading'));
        self::assertSelectorExists('.reading[data-date="2020-06-11"]');

        $this->client->clickLink('Zobacz wykres');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->client->getCrawler()->filter('[data-series="systolic"] circle'));
        self::assertSelectorExists('[data-series="systolic"] circle[data-czas="2020-06-11T09:00:00"]');
        self::assertSelectorExists('[aria-label="Usuń filtr: Skurczowe od 130 mmHg"]');
        self::assertSelectorExists('[aria-label="Usuń filtr: Rozkurczowe do 85 mmHg"]');
        $this->client->click($this->client->getCrawler()->filter('[aria-label="Usuń filtr: Skurczowe od 130 mmHg"]')->link());
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->client->getCrawler()->filter('[data-series="systolic"] circle'));
        self::assertSelectorNotExists('[aria-label="Usuń filtr: Skurczowe od 130 mmHg"]');
        self::assertSelectorExists('[aria-label="Usuń filtr: Rozkurczowe do 85 mmHg"]');
        $this->client->clickLink('Wyczyść filtry');
        self::assertCount(4, $this->client->getCrawler()->filter('[data-series="systolic"] circle'));
    }

    public function testFiltrTetnaDzialaNaWykresieIOdrzucaBledneZakresy(): void
    {
        foreach ([['2020-06-11 09:00:00', 65], ['2020-06-11 10:00:00', 81]] as [$date, $pulse]) {
            $this->db->insert('pomiar_tetna', ['uzytkownik_id' => $this->userId, 'data_pomiaru' => $date, 'tetno' => $pulse]);
        }

        $this->client->request('GET', '/pomiary/tetno/wykres?od=2020-06-11&do=2020-06-11&min=70&max=85');
        self::assertSelectorExists('[data-tetno="81"]');
        self::assertSelectorNotExists('[data-tetno="65"]');
        $this->client->clickLink('Historia pomiarów');
        self::assertSelectorExists('.reading[data-value="81"]');
        self::assertSelectorNotExists('.reading[data-value="65"]');

        $this->client->request('GET', '/pomiary/tetno/wykres?min=99&max=70');
        self::assertSelectorTextContains('[data-error-for="max"]', 'Górna granica');
        self::assertSelectorNotExists('[data-tetno]');
        $this->client->request('GET', '/pomiary/tetno/edycja?od=2020-06-31&min[]=10');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-error-for="do"]', 'Podaj prawidłowy zakres dat.');
        self::assertSelectorTextContains('[data-error-for="min"]', 'Podaj nieujemną liczbę całkowitą.');
        self::assertSelectorNotExists('.reading');
    }
}
