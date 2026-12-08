<?php

namespace App\Tests;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Przypomnienie;
use App\Entity\Udostepnienie;
use App\Entity\Uzytkownik;
use App\Repository\UzytkownikRepository;
use App\Service\PasswordResetService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class AccountTest extends WebTestCase
{
    private KernelBrowser $client;
    private static int $clientNumber = 0;
    private const PASSWORD = 'Bezpieczne-haslo-2026';

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.(++self::$clientNumber));
        self::getContainer()->get('cache.rate_limiter')->clear();
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertStringEndsWith('_test', $connection->getDatabase(), 'Tests must use a separate database.');
        foreach (['pomiar_cisnienia', 'pomiar_tetna', 'przypomnienie', 'udostepnienie', 'uzytkownik'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    public function testRegistrationHashesPasswordAndNormalizesEmail(): void
    {
        $this->register('  JAN@EXAMPLE.COM  ', password: 'abc123');
        self::assertResponseRedirects('/logowanie', 303);
        $user = self::getContainer()->get(UzytkownikRepository::class)->loadUserByIdentifier('jan@example.com');
        self::assertNotNull($user);
        self::assertSame('Jan', $user->getImie());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame('aktywne', $user->getStatusKonta());
        self::assertNotSame('abc123', $user->getHasloHash());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'abc123'));
    }

    public function testDuplicateEmailIsRejectedRegardlessOfCase(): void
    {
        $this->createUser();
        $this->register(' JAN@EXAMPLE.COM ');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ten adres e-mail jest już używany.');
        self::assertSame(1, self::getContainer()->get(UzytkownikRepository::class)->count([]));
    }

    public function testRegistrationValidatesRequiredFieldsPasswordAndConsent(): void
    {
        $this->register('niepoprawny-email', password: 'abc12', name: '', consent: false);
        self::assertResponseStatusCodeSame(422);
        foreach (['Podaj imię.', 'Podaj poprawny adres e-mail.', 'co najmniej 6 znaków', 'Zaakceptuj regulamin'] as $message) {
            self::assertSelectorTextContains('body', $message);
        }
        self::assertSame(0, self::getContainer()->get(UzytkownikRepository::class)->count([]));
    }

    public function testRegistrationRejectsMismatchedPasswords(): void
    {
        $this->register(secondPassword: 'Inne-bezpieczne-haslo');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Podane hasła muszą być takie same.');
    }

    public function testRegistrationRejectsPasswordWithoutDigit(): void
    {
        $this->register(password: 'abcdef');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Hasło musi zawierać co najmniej jedną cyfrę.');
        self::assertSame(0, self::getContainer()->get(UzytkownikRepository::class)->count([]));
    }

    public function testRegistrationRejectsInvalidCsrfAndExtraPrivilegeFields(): void
    {
        $crawler = $this->client->request('GET', '/rejestracja');
        $values = $crawler->selectButton('Zarejestruj')->form()->getPhpValues();
        $values['registration'] = array_merge($values['registration'], [
            'imie' => 'Jan', 'email' => 'jan@example.com', 'plainPassword' => ['first' => self::PASSWORD, 'second' => self::PASSWORD],
            'acceptTerms' => '1', '_token' => 'invalid', 'rola' => 'ROLE_ADMIN',
        ]);
        $this->client->request('POST', '/rejestracja', $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, self::getContainer()->get(UzytkownikRepository::class)->count([]));
    }

    public function testAnonymousUserCannotAccessAccount(): void
    {
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('http://localhost/logowanie');
    }

    public function testLoginAndLogoutInvalidateSession(): void
    {
        $this->createUser();
        $this->login(' JAN@EXAMPLE.COM ');
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Pomiary zdrowia');
        $this->client->request('GET', '/konto');
        self::assertSelectorTextContains('body', 'jan@example.com');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        $oldCookies = clone $this->client->getCookieJar();
        $this->client->submitForm('Wyloguj');
        self::assertResponseRedirects('/logowanie');
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('http://localhost/logowanie');
        foreach ($oldCookies->all() as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('http://localhost/logowanie');
    }

    public function testInvalidLoginAndInvalidCsrfDoNotAuthenticate(): void
    {
        $this->createUser();
        $this->login(password: 'niepoprawne-haslo');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Nieprawidłowy e-mail lub hasło.');
        $this->client->submitForm('Zaloguj', ['email' => 'jan@example.com', 'password' => self::PASSWORD, '_csrf_token' => 'invalid']);
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('http://localhost/logowanie');
    }

    public function testLogoutRequiresCsrfAndDoesNotAcceptGet(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/wylogowanie');
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', '/wylogowanie', ['_csrf_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/konto');
        self::assertResponseIsSuccessful();
    }

    public function testLegalDocumentsArePublicAndLinkedFromRegistration(): void
    {
        foreach (['/regulamin', '/polityka-prywatnosci'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('article h1');
        }
        $this->client->request('GET', '/rejestracja');
        self::assertSelectorExists('input[name="registration[acceptTerms]"]');
        self::assertSelectorExists('a[href="https://wykresix.example/regulamin"]');
        self::assertSelectorExists('a[href="https://wykresix.example/prywatnosc"]');
    }

    public function testInactiveAccountCannotLoginOrResetPassword(): void
    {
        $this->createUser(status: 'zablokowane');
        $this->login();
        self::assertResponseRedirects('/logowanie');
        $this->requestReset();
        self::assertEmailCount(0);
    }

    public function testLoginAttemptsAreLimited(): void
    {
        $this->createUser();
        for ($i = 0; $i < 6; ++$i) {
            $this->login(password: 'niepoprawne-haslo');
        }
        $this->login();
        self::assertResponseRedirects('/logowanie');
    }

    public function testIdleSessionExpiresAfterThirtyMinutes(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('GET', '/konto');
        self::assertResponseIsSuccessful();
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($this->client->getCookieJar()->get($session->getName())->getValue());
        $session->start();
        $session->set('account_last_activity', time() - 1801);
        $session->save();
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('/logowanie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', '30 minutach bezczynności');
    }

    public function testPasswordResetIsSentByEmailAndCanOnlyBeUsedOnce(): void
    {
        $this->createUser();
        $this->requestReset('Jan@Example.com');
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertEmailTextBodyContains($message, 'Kod jest jednorazowy');
        self::assertSame('jan@example.com', $message->getTo()[0]->getAddress());
        preg_match('/Kod do ustawienia nowego hasła w Wykresix: (\d{6})/', $message->getTextBody(), $matches);
        self::assertCount(2, $matches);
        $code = $matches[1];
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(hash('sha256', $code), $em->getConnection()->fetchOne('SELECT reset_token_hash FROM uzytkownik'));
        $this->client->followRedirect();
        self::assertSelectorNotExists('[data-password-reset-console]');
        self::assertStringNotContainsString('F12', $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('nie istnieje', $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('body', 'Kod wyślemy na podany adres e-mail.');
        $this->client->submitForm('Potwierdź kod', ['code' => $code]);
        self::assertResponseRedirects('/reset-hasla');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        $this->client->followRedirect();
        $this->client->submitForm('Zapisz nowe hasło', [
            'reset_password[plainPassword][first]' => 'abc123',
            'reset_password[plainPassword][second]' => 'abc123',
        ]);
        self::assertResponseRedirects('/logowanie', 303);
        $this->client->request('GET', '/odzyskaj-haslo');
        $this->client->submitForm('Potwierdź kod', ['code' => $code]);
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        $this->login(password: self::PASSWORD);
        self::assertResponseRedirects('/logowanie');
        $this->login(password: 'abc123');
        self::assertResponseRedirects('/');
    }

    public function testUnknownEmailHasTheSameResetConfirmation(): void
    {
        $this->requestReset('nieistnieje@example.com');
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Kod wyślemy na podany adres e-mail.');
        self::assertStringNotContainsString('nie istnieje', $this->client->getResponse()->getContent());
        self::assertSelectorNotExists('[data-password-reset-console]');
    }

    public function testMissingGatewayDoesNotExposeResetLinkOutsideDevelopment(): void
    {
        $this->createUser();
        $this->client->disableReboot();
        $container = self::getContainer();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $reset = new PasswordResetService(
            $container->get(UzytkownikRepository::class),
            $container->get(EntityManagerInterface::class),
            $mailer,
            new NullLogger(),
            new RateLimiterFactory(['id' => 'console_reset_test', 'policy' => 'fixed_window', 'limit' => 5, 'interval' => '1 hour'], new InMemoryStorage()),
            'noreply@wykresix.example', null,
        );
        $container->set(PasswordResetService::class, $reset);
        $this->requestReset();
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        $this->client->followRedirect();
        self::assertSelectorNotExists('[data-password-reset-console]');
        $hash = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT reset_token_hash FROM uzytkownik');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
    }

    public function testResetFormRejectsWeakPasswordAndInvalidCsrf(): void
    {
        $this->createUser();
        $this->requestReset();
        preg_match('/Wykresix: (\d{6})/', self::getMailerMessage()->getTextBody(), $matches);
        $this->client->followRedirect();
        $this->client->submitForm('Potwierdź kod', ['code' => $matches[1]]);
        $this->client->followRedirect();
        $this->client->submitForm('Zapisz nowe hasło', [
            'reset_password[plainPassword][first]' => 'abc12',
            'reset_password[plainPassword][second]' => 'abc12',
            'reset_password[_token]' => 'invalid',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'co najmniej 6 znaków');
        $user = self::getContainer()->get(UzytkownikRepository::class)->loadUserByIdentifier('jan@example.com');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
    }

    public function testNewResetRequestInvalidatesPreviousToken(): void
    {
        $this->createUser();
        $this->requestReset();
        preg_match('/Wykresix: (\d{6})/', self::getMailerMessage()->getTextBody(), $first);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE uzytkownik SET reset_requested_at = ?', ['2000-01-01 00:00:00']);
        $this->requestReset();
        self::assertEmailCount(1);
        preg_match('/Wykresix: (\d{6})/', self::getMailerMessage()->getTextBody(), $second);
        self::assertNotSame($first[1], $second[1]);
        $this->client->followRedirect();
        $this->client->submitForm('Potwierdź kod', ['code' => $first[1]]);
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        $this->client->followRedirect();
        $this->client->submitForm('Potwierdź kod', ['code' => $second[1]]);
        self::assertResponseRedirects('/reset-hasla');
    }

    public function testResetRequestsAreLimitedPerIp(): void
    {
        for ($i = 0; $i < 6; ++$i) {
            $email = 'konto'.$i.'@example.com';
            $this->createUser($email);
            $this->requestReset($email);
            self::assertEmailCount($i < 5 ? 1 : 0);
            self::assertResponseRedirects('/odzyskaj-haslo', 303);
        }
    }

    public function testResetRequestIsValidatedAndRequiresCsrf(): void
    {
        $this->createUser();
        $this->client->request('GET', '/odzyskaj-haslo');
        $this->client->submitForm('Wyślij kod', ['forgot_password[email]' => 'invalid', 'forgot_password[_token]' => 'invalid']);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testExpiredAndMalformedResetTokensAreRejected(): void
    {
        $user = $this->createUser();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->update('uzytkownik', [
            'reset_token_hash' => hash('sha256', '123456'), 'reset_expires_at' => '2000-01-01 00:00:00',
        ], ['id' => $user->getId()]);
        $this->client->request('GET', '/odzyskaj-haslo');
        foreach (['123456', '000000', '12'] as $invalid) {
            $this->client->submitForm('Potwierdź kod', ['code' => $invalid]);
            self::assertResponseRedirects('/odzyskaj-haslo', 303);
            $this->client->followRedirect();
            self::assertSelectorTextContains('body', 'Kod jest nieprawidłowy lub wygasł.');
        }
        $this->client->submitForm('Potwierdź kod', ['code' => '123456', '_token' => 'invalid']);
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
        $this->client->request('GET', '/reset-hasla');
        self::assertResponseRedirects('/odzyskaj-haslo', 303);
    }

    public function testRepeatedResetRequestsDoNotSendMoreEmail(): void
    {
        $this->createUser();
        $this->requestReset();
        self::assertEmailCount(1);
        $this->requestReset();
        self::assertEmailCount(0);
    }

    public function testPasswordResetInvalidatesAnExistingAuthenticatedSession(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('GET', '/konto');
        self::assertResponseIsSuccessful();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $hash = self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Nowe-inne-haslo-2026');
        $em->getConnection()->update('uzytkownik', ['haslo_hash' => $hash], ['id' => $user->getId()]);
        $this->client->request('GET', '/konto');
        self::assertResponseRedirects('http://localhost/logowanie');
    }

    public function testAccountPageOnlyShowsTheCurrentUser(): void
    {
        $first = $this->createUser();
        $second = $this->createUser('anna@example.com', 'Anna');
        $this->client->loginUser($first);
        $this->client->request('GET', '/konto?id='.$second->getId());
        self::assertSelectorTextContains('body', 'jan@example.com');
        self::assertSelectorTextNotContains('body', 'anna@example.com');
        $this->client->loginUser($second);
        $this->client->request('GET', '/konto');
        self::assertSelectorTextContains('body', 'anna@example.com');
        self::assertSelectorTextNotContains('body', 'jan@example.com');
    }

    public function testAllExistingOwnedDataIsFilteredByAccount(): void
    {
        $first = $this->createUser();
        $second = $this->createUser('anna@example.com');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ([$first, $second] as $user) {
            $id = $user->getId();
            $connection->insert('pomiar_cisnienia', ['uzytkownik_id' => $id, 'cisnienie_skurczowe' => 120, 'cisnienie_rozkurczowe' => 80, 'data_pomiaru' => '2026-12-02 12:00:00']);
            $connection->insert('pomiar_tetna', ['uzytkownik_id' => $id, 'tetno' => 70, 'data_pomiaru' => '2026-12-02 12:00:00']);
            $connection->insert('przypomnienie', ['uzytkownik_id' => $id, 'rodzaj_pomiaru' => 'tetno', 'godzina' => '12:00:00', 'aktywne' => 1]);
            $connection->insert('udostepnienie', ['wlasciciel_id' => $id, 'odbiorca_id' => $id === $first->getId() ? $second->getId() : $first->getId(), 'status_zgody' => 'aktywne']);
        }
        // Without an authenticated request, even repository findAll() is denied.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach (self::ownedEntities() as [$class]) {
            self::assertSame([], $em->getRepository($class)->findAll());
        }
        foreach ([$first, $second] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/konto');
            $em = self::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            foreach (self::ownedEntities() as [$class]) {
                $rows = $em->getRepository($class)->findAll();
                self::assertCount(1, $rows);
                $owner = $rows[0] instanceof Udostepnienie ? $rows[0]->getWlascicielId() : $rows[0]->getUzytkownikId();
                self::assertSame($user->getId(), $owner);
            }
        }
    }

    #[DataProvider('ownedEntities')]
    public function testCannotInsertDataForAnotherUser(string $class): void
    {
        $first = $this->createUser();
        $second = $this->createUser('anna@example.com');
        $this->client->loginUser($first);
        $this->client->request('GET', '/konto');
        $entity = match ($class) {
            PomiarCisnienia::class => (new PomiarCisnienia())->setUzytkownikId($second->getId())->setCisnienieSkurczowe(120)->setCisnienieRozkurczowe(80)->setDataPomiaru(new \DateTime()),
            PomiarTetna::class => (new PomiarTetna())->setUzytkownikId($second->getId())->setTetno(70)->setDataPomiaru(new \DateTime()),
            Przypomnienie::class => (new Przypomnienie())->setUzytkownikId($second->getId())->setRodzajPomiaru('tetno')->setGodzina(new \DateTime())->setAktywne(true),
            Udostepnienie::class => (new Udostepnienie())->setWlascicielId($second->getId())->setOdbiorcaId($first->getId())->setStatusZgody('aktywne'),
        };
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($entity);
        $this->expectException(AccessDeniedException::class);
        $em->flush();
    }

    public static function ownedEntities(): iterable
    {
        yield 'ciśnienie' => [PomiarCisnienia::class];
        yield 'tętno' => [PomiarTetna::class];
        yield 'przypomnienia' => [Przypomnienie::class];
        yield 'udostępnienia' => [Udostepnienie::class];
    }

    public function testOwnerCanSaveAndUpdateTheirOwnData(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('GET', '/konto');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $measurement = (new PomiarTetna())->setUzytkownikId($user->getId())->setTetno(70)->setDataPomiaru(new \DateTime());
        $em->persist($measurement);
        $em->flush();
        $id = $measurement->getId();
        $measurement->setTetno(75);
        $em->flush();
        $em->clear();
        self::assertSame(75, $em->find(PomiarTetna::class, $id)->getTetno());
    }

    #[DataProvider('foreignWriteOperations')]
    public function testCannotModifyDeleteOrTakeOwnershipOfForeignData(string $operation): void
    {
        $first = $this->createUser();
        $second = $this->createUser('anna@example.com');
        $this->client->loginUser($first);
        $this->client->request('GET', '/konto');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $second->getId(), 'tetno' => 70, 'data_pomiaru' => '2026-12-02 12:00:00']);
        $id = (int) $connection->lastInsertId();
        self::assertNull($em->getRepository(PomiarTetna::class)->find($id));
        // Simulate an entity accidentally loaded outside the scoped repository.
        $em->getFilters()->disable('account_data');
        $foreign = $em->find(PomiarTetna::class, $id);
        $em->getFilters()->enable('account_data')->setParameter('user_id', $first->getId());
        match ($operation) {
            'update' => $foreign->setTetno(90),
            'delete' => $em->remove($foreign),
            'take ownership' => $foreign->setUzytkownikId($first->getId()),
        };
        $this->expectException(AccessDeniedException::class);
        $em->flush();
    }

    public static function foreignWriteOperations(): iterable
    {
        yield ['update'];
        yield ['delete'];
        yield ['take ownership'];
    }

    public function testWartosciReferencyjneZKontaPojawiajaSieNaWykresach(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('GET', '/konto');
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('pulse', '75');
        self::assertInputValueSame('systolic', '120');
        self::assertInputValueSame('diastolic', '80');

        $this->client->submitForm('Zapisz wartości referencyjne', [
            'pulse' => '90',
            'systolic' => '130',
            'diastolic' => '85',
        ]);
        self::assertResponseRedirects('/konto');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.notice-success', 'Wartości referencyjne zostały zapisane.');
        self::assertInputValueSame('pulse', '90');

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->insert('pomiar_tetna', ['uzytkownik_id' => $user->getId(), 'tetno' => 72, 'data_pomiaru' => '2026-12-08 10:00:00']);
        $connection->insert('pomiar_cisnienia', [
            'uzytkownik_id' => $user->getId(),
            'cisnienie_skurczowe' => 128,
            'cisnienie_rozkurczowe' => 82,
            'data_pomiaru' => '2026-12-08 10:00:00',
        ]);
        $this->client->request('GET', '/pomiary/tetno/wykres');
        self::assertSelectorExists('[data-reference="90"]');
        self::assertSelectorNotExists('[data-reference="75"]');
        $this->client->request('GET', '/pomiary/cisnienie/wykres');
        self::assertSelectorExists('[data-reference="130"]');
        self::assertSelectorExists('[data-reference="85"]');
        self::assertSelectorNotExists('[data-reference="120"]');

        $this->client->request('GET', '/konto');
        $this->client->submitForm('Zapisz wartości referencyjne', [
            'pulse' => '10',
            'systolic' => '80',
            'diastolic' => '90',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#reference-pulse-error', 'od 30 do 250');
        self::assertSelectorTextContains('#reference-systolic-error', 'wyższe od rozkurczowego');
        $zapisany = self::getContainer()->get(UzytkownikRepository::class)->find($user->getId());
        self::assertSame(90, $zapisany->getReferencjaTetna());
        self::assertSame(130, $zapisany->getReferencjaSkurczowa());
    }

    private function createUser(string $email = 'jan@example.com', string $name = 'Jan', string $status = 'aktywne'): Uzytkownik
    {
        $user = (new Uzytkownik())->setEmail($email)->setImie($name)->setNazwisko('')->setRola('ROLE_USER')->setStatusKonta($status);
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function register(string $email = 'jan@example.com', string $password = self::PASSWORD, string $name = 'Jan', bool $consent = true, ?string $secondPassword = null, array $extra = []): void
    {
        $this->client->request('GET', '/rejestracja');
        $this->client->submitForm('Zarejestruj', array_merge([
            'registration[imie]' => $name, 'registration[email]' => $email,
            'registration[plainPassword][first]' => $password,
            'registration[plainPassword][second]' => $secondPassword ?? $password,
            'registration[acceptTerms]' => $consent,
        ], $extra));
    }

    private function login(string $email = 'jan@example.com', string $password = self::PASSWORD): void
    {
        $this->client->request('GET', '/logowanie');
        $this->client->submitForm('Zaloguj', ['email' => $email, 'password' => $password]);
    }

    private function requestReset(string $email = 'jan@example.com'): void
    {
        $this->client->request('GET', '/odzyskaj-haslo');
        $this->client->submitForm('Wyślij kod', ['forgot_password[email]' => $email]);
    }
}
