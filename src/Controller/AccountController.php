<?php

namespace App\Controller;

use App\Entity\Uzytkownik;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AccountController extends AbstractController
{
    #[Route('/konto', name: 'app_account', methods: ['GET'])]
    public function account(#[CurrentUser] Uzytkownik $user): Response
    {
        return $this->render('account/index.html.twig', ['user' => $user]);
    }
}
