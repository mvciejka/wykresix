<?php

namespace App\Service;

use App\Repository\UzytkownikRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class PasswordResetService
{
    public function __construct(
        private readonly UzytkownikRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.password_reset')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(env: 'MAILER_FROM')]
        private readonly string $sender,
        #[Autowire(env: 'default::MAILER_DSN')]
        private readonly ?string $mailerDsn,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
    ) {
    }

    public function isEmailConfigured(): bool
    {
        return $this->mailerDsn !== null && trim($this->mailerDsn) !== '' && !str_starts_with($this->mailerDsn, 'null://');
    }

    public function request(string $email, string $ip): ?string
    {
        $localConsole = $this->environment === 'dev' && !$this->isEmailConfigured();
        if (!$localConsole && !$this->limiter->create(hash('sha256', $ip))->consume()->isAccepted()) {
            return null;
        }

        $user = $this->users->loadUserByIdentifier($email);
        if ($user === null || $user->getStatusKonta() !== 'aktywne') {
            return null;
        }

        $now = new \DateTimeImmutable();
        $connection = $this->em->getConnection();
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $hash = hash('sha256', $code);
            try {
                $updated = $connection->executeStatement(
                    'UPDATE uzytkownik SET reset_token_hash = ?, reset_expires_at = ?, reset_requested_at = ? WHERE id = ? AND (? = 1 OR reset_requested_at IS NULL OR reset_requested_at <= ?)',
                    [$hash, $now->modify('+1 hour')->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'), $user->getId(), (int) $localConsole, $now->modify('-1 minute')->format('Y-m-d H:i:s')],
                );
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            if ($updated !== 1) {
                return null;
            }

            if (!$this->isEmailConfigured()) {
                return $code;
            }

            try {
                $this->mailer->send((new Email())
                    ->from($this->sender)
                    ->to($user->getEmail())
                    ->subject('Wykresix — kod do zmiany hasła')
                    ->text("Kod do ustawienia nowego hasła w Wykresix: {$code}\n\nKod jest jednorazowy i ważny przez godzinę. Jeśli nie prosisz o zmianę hasła, pomiń tę wiadomość."));
            } catch (TransportExceptionInterface) {
                $connection->executeStatement(
                    'UPDATE uzytkownik SET reset_token_hash = NULL, reset_expires_at = NULL, reset_requested_at = NULL WHERE id = ? AND reset_token_hash = ?',
                    [$user->getId(), $hash],
                );
                // Do not log recipient addresses, reset codes, or transport payloads.
                $this->logger->error('Nie udało się wysłać wiadomości resetowania hasła. Sprawdź konfigurację SMTP.');
            }

            return null;
        }

        return null;
    }
}
