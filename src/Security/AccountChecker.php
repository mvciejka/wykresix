<?php

namespace App\Security;

use App\Entity\Uzytkownik;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class AccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof Uzytkownik && $user->getStatusKonta() !== 'aktywne') {
            throw new CustomUserMessageAccountStatusException('Nieprawidłowy e-mail lub hasło.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
