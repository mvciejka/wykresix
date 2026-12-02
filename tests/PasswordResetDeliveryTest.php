<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use App\Repository\UzytkownikRepository;
use App\Service\PasswordResetService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PasswordResetDeliveryTest extends TestCase
{
    #[DataProvider('missingGatewayConfigurations')]
    public function testMissingGatewayReturnsUsableLinkWithoutSendingEmail(?string $dsn): void
    {
        $connection = $this->createMock(Connection::class);
        $storedHash = null;
        $connection->expects(self::once())->method('executeStatement')->willReturnCallback(
            static function (string $sql, array $parameters) use (&$storedHash): int {
                $storedHash = $parameters[0];

                return 1;
            },
        );
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $stream = fopen('php://memory', 'w+');
        try {
            $url = $this->service($dsn, $connection, $mailer, new Logger('info', $stream))->request('jan@example.test', '192.0.2.1');
            rewind($stream);
            self::assertSame('', stream_get_contents($stream));
            self::assertNotNull($url);
            self::assertSame(1, preg_match('~https://wykresix\.example/reset-hasla/([a-f0-9]{64})~', $url, $matches));
            self::assertSame(hash('sha256', $matches[1]), $storedHash);
        } finally {
            fclose($stream);
        }
    }

    public static function missingGatewayConfigurations(): iterable
    {
        yield 'unset' => [null];
        yield 'empty' => [''];
        yield 'disabled' => ['null://null'];
    }

    public function testLocalConsoleAllowsRepeatedDevelopmentAttempts(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(6))->method('executeStatement')->willReturn(1);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $stream = fopen('php://memory', 'w+');
        try {
            $reset = $this->service(null, $connection, $mailer, new Logger('info', $stream), 'dev');
            $urls = [];
            for ($i = 0; $i < 6; ++$i) {
                $urls[] = $reset->request('jan@example.test', '192.0.2.1');
                self::assertNotNull($urls[$i]);
            }
            self::assertCount(6, array_unique($urls));
        } finally {
            fclose($stream);
        }
    }

    public function testConfiguredGatewaySendsEmailWithoutPrintingLink(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')->willReturn(1);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(static function (Email $email): bool {
            return $email->getTo()[0]->getAddress() === 'jan@example.test'
                && preg_match('~https://wykresix\.example/reset-hasla/[a-f0-9]{64}~', $email->getTextBody()) === 1;
        }));
        $stream = fopen('php://memory', 'w+');
        try {
            $this->service('smtp://mailer.invalid:1025', $connection, $mailer, new Logger('info', $stream))
                ->request('jan@example.test', '192.0.2.1');
            rewind($stream);
            self::assertSame('', stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    public function testConfiguredGatewayFailureInvalidatesTokenWithoutPrintingLink(): void
    {
        $updates = [];
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(2))->method('executeStatement')->willReturnCallback(
            static function (string $sql, array $parameters) use (&$updates): int {
                $updates[] = $parameters;

                return 1;
            },
        );
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new TransportException('Brak połączenia.'));
        $stream = fopen('php://memory', 'w+');
        try {
            $this->service('smtp://mailer.invalid:1025', $connection, $mailer, new Logger('info', $stream))
                ->request('jan@example.test', '192.0.2.1');
            rewind($stream);
            $output = stream_get_contents($stream);
            self::assertStringContainsString('Nie udało się wysłać wiadomości', $output);
            self::assertStringNotContainsString('/reset-hasla/', $output);
            self::assertSame([7, $updates[0][0]], $updates[1]);
        } finally {
            fclose($stream);
        }
    }

    private function service(?string $dsn, Connection $connection, MailerInterface $mailer, Logger $logger, string $environment = 'prod'): PasswordResetService
    {
        $user = (new Uzytkownik())->setId(7)->setEmail('jan@example.test')->setStatusKonta('aktywne');
        $users = $this->createMock(UzytkownikRepository::class);
        $users->method('loadUserByIdentifier')->willReturn($user);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/reset-hasla/'.$parameters['token']);

        return new PasswordResetService(
            $users, $em, $mailer, $urls, $logger,
            new RateLimiterFactory(['id' => 'password_reset_test', 'policy' => 'fixed_window', 'limit' => 5, 'interval' => '1 hour'], new InMemoryStorage()),
            'noreply@wykresix.example', 'https://wykresix.example', $dsn, $environment,
        );
    }
}
