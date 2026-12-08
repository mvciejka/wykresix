<?php

namespace App\Controller;

use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AccountController extends AbstractController
{
    #[Route('/konto', name: 'app_account', methods: ['GET', 'POST'])]
    public function account(Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $values = [
            'pulse' => (string) $user->getReferencjaTetna(),
            'systolic' => (string) $user->getReferencjaSkurczowa(),
            'diastolic' => (string) $user->getReferencjaRozkurczowa(),
        ];
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('account_references', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Nieprawidłowy token formularza.');
            }
            $wynik = self::sprawdz($request->request->all());
            $values = $wynik['values'];
            $errors = $wynik['errors'];
            if ($errors === []) {
                $user
                    ->setReferencjaTetna((int) $values['pulse'])
                    ->setReferencjaSkurczowa((int) $values['systolic'])
                    ->setReferencjaRozkurczowa((int) $values['diastolic']);
                $em->flush();
                $this->addFlash('success', 'Wartości referencyjne zostały zapisane.');

                return $this->redirectToRoute('app_account');
            }
        }

        return $this->render('account/index.html.twig', [
            'user' => $user,
            'values' => $values,
            'errors' => $errors,
            'pola' => [
                'pulse' => DanePomiaru::pola('tetno')['pulse'],
                'systolic' => DanePomiaru::pola('cisnienie')['systolic'],
                'diastolic' => DanePomiaru::pola('cisnienie')['diastolic'],
            ],
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * @param array<string, mixed> $dane
     *
     * @return array{values: array<string, string>, errors: array<string, string>}
     */
    private static function sprawdz(array $dane): array
    {
        $pola = [
            'pulse' => DanePomiaru::pola('tetno')['pulse'],
            'systolic' => DanePomiaru::pola('cisnienie')['systolic'],
            'diastolic' => DanePomiaru::pola('cisnienie')['diastolic'],
        ];
        $wartosci = [];
        $bledy = [];
        foreach ($pola as $klucz => $pole) {
            $tekst = $wartosci[$klucz] = DanePomiaru::tekst($dane[$klucz] ?? null);
            if (!ctype_digit($tekst) || (int) $tekst < $pole['min'] || (int) $tekst > $pole['max']) {
                $bledy[$klucz] = sprintf('Podaj liczbę całkowitą od %d do %d.', $pole['min'], $pole['max']);
            }
        }
        if (!isset($bledy['systolic'], $bledy['diastolic']) && $wartosci['systolic'] !== '' && $wartosci['diastolic'] !== '' && (int) $wartosci['systolic'] <= (int) $wartosci['diastolic']) {
            $bledy['systolic'] = 'Ciśnienie skurczowe musi być wyższe od rozkurczowego.';
        }

        return ['values' => $wartosci, 'errors' => $bledy];
    }
}
