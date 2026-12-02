<?php

namespace App\Controller;

use App\Entity\Uzytkownik;
use App\Form\ForgotPasswordType;
use App\Form\RegistrationType;
use App\Form\ResetPasswordType;
use App\Repository\UzytkownikRepository;
use App\Service\PasswordResetService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'APP_TERMS_URL')] private readonly string $termsUrl,
        #[Autowire(env: 'APP_PRIVACY_URL')] private readonly string $privacyUrl,
    ) {
    }

    #[Route('/logowanie', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        return $this->render('security/login.html.twig', [
            'email' => $authentication->getLastUsername(),
            'error' => $authentication->getLastAuthenticationError(),
        ]);
    }

    #[Route('/wylogowanie', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Wylogowanie obsługuje firewall Symfony.');
    }

    #[Route('/rejestracja', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        $user = (new Uzytkownik())->setNazwisko('');
        $form = $this->createForm(RegistrationType::class, $user)->handleRequest($request);
        $legalReady = $this->termsUrl !== '' && $this->privacyUrl !== '';
        if ($form->isSubmitted() && !$legalReady) {
            $form->addError(new FormError('Rejestracja będzie dostępna po opublikowaniu regulaminu i polityki prywatności.'));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setHasloHash($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $user->setRola('ROLE_USER')->setStatusKonta('aktywne');
            try {
                $em->persist($user);
                $em->flush();
                $this->addFlash('success', 'Konto zostało utworzone. Możesz się zalogować.');

                return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->get('email')->addError(new FormError('Ten adres e-mail jest już używany.'));
            }
        }

        return $this->render('security/register.html.twig', ['form' => $form, 'legal_ready' => $legalReady]);
    }

    #[Route('/odzyskaj-haslo', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function forgot(Request $request, PasswordResetService $reset): Response
    {
        $consoleDelivery = $this->getParameter('kernel.environment') === 'dev' && !$reset->isEmailConfigured();
        $consoleReset = $request->getSession()->remove('dev_password_reset_console');
        $form = $this->createForm(ForgotPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $code = $reset->request($form->get('email')->getData(), $request->getClientIp() ?? 'unknown');
            if ($consoleDelivery && is_string($code) && $code !== '') {
                $request->getSession()->set('dev_password_reset_console', ['code' => $code]);
            }
            $this->addFlash('success', 'Kod wyślemy na podany adres e-mail.');

            return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
        }

        $consoleCode = $consoleDelivery ? ($consoleReset['code'] ?? null) : null;

        return $this->render('security/forgot.html.twig', [
            'form' => $form,
            'console_code' => is_string($consoleCode) && $consoleCode !== '' ? $consoleCode : null,
        ]);
    }

    #[Route('/reset-hasla/kod', name: 'app_reset_code', methods: ['POST'])]
    public function submitCode(
        Request $request,
        UzytkownikRepository $users,
        #[Autowire(service: 'limiter.password_reset_verify')]
        RateLimiterFactoryInterface $attempts,
    ): Response {
        if (!$this->isCsrfTokenValid('reset_code', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Formularz wygasł. Poproś o nowy kod.');

            return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
        }
        if (!$attempts->create(hash('sha256', $request->getClientIp() ?? 'unknown'))->consume()->isAccepted()) {
            $this->addFlash('error', 'Zbyt wiele prób. Odczekaj i poproś o nowy kod.');

            return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
        }

        $code = (string) $request->request->get('code', '');
        if (preg_match('/\A\d{6}\z/', $code) === 1 && $users->findForPasswordReset(hash('sha256', $code))) {
            $request->getSession()->set('password_reset_hash', hash('sha256', $code));

            return $this->redirectToRoute('app_reset_password');
        }

        $this->addFlash('error', 'Kod jest nieprawidłowy lub wygasł.');

        return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/reset-hasla', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(Request $request, UzytkownikRepository $users, UserPasswordHasherInterface $hasher): Response
    {
        $hash = $request->getSession()->get('password_reset_hash', '');
        $user = $hash !== '' ? $users->findForPasswordReset($hash) : null;
        if ($user === null) {
            return $this->invalidReset($request);
        }

        $form = $this->createForm(ResetPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $passwordHash = $hasher->hashPassword($user, $form->get('plainPassword')->getData());
            if (!$users->consumePasswordReset($hash, $passwordHash)) {
                return $this->invalidReset($request);
            }

            $request->getSession()->invalidate();
            $this->addFlash('success', 'Hasło zostało zmienione. Zaloguj się nowym hasłem.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/reset.html.twig', ['form' => $form]);
    }

    private function invalidReset(Request $request): Response
    {
        $request->getSession()->remove('password_reset_hash');
        $this->addFlash('error', 'Kod jest nieprawidłowy lub wygasł. Poproś o nowy kod.');

        return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
    }
}
