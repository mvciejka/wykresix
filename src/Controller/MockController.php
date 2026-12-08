<?php

namespace App\Controller;

use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use App\Wykres\WidokWykresu;
use App\Wykres\WykresCisnienia;
use App\Wykres\WykresTetna;
use App\Wykres\ZakresDat;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MockController extends AbstractController
{
    private const DOMYSLNY_PROFIL = 'sredni';
    private const PROFILE_REFERENCYJNE = [
        'mlody' => [
            'etykieta' => 'Osoba młoda',
            'tetno' => ['pulse' => 70],
            'cisnienie' => ['systolic' => 115, 'diastolic' => 75],
        ],
        'sredni' => [
            'etykieta' => 'Osoba w średnim wieku',
            'tetno' => ['pulse' => 75],
            'cisnienie' => ['systolic' => 120, 'diastolic' => 80],
        ],
        'starszy' => [
            'etykieta' => 'Osoba starsza',
            'tetno' => ['pulse' => 80],
            'cisnienie' => ['systolic' => 125, 'diastolic' => 85],
        ],
    ];

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(
        #[CurrentUser] Uzytkownik $user,
        PomiarTetnaRepository $measurements
    ): Response {
        return $this->render(
            'mock/home.html.twig',
            [
                'pulseCount' => $measurements->count([
                    'uzytkownik_id' => $user->getId()
                ])
            ]
        );
    }

    #[Route('/pomiary/{kind}/dodaj', name: 'app_mock_add', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function add(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em, PomiarTetnaRepository $measurements): Response
    {
        if ($kind === 'tetno' && $request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('pulse_add', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Nieprawidłowy token formularza.');
            }
            [$value, $date, $errors] = $this->parsePulse($request);
            if (!$errors) {
                $em->persist((new PomiarTetna())->setUzytkownikId($user->getId())->setTetno($value)->setDataPomiaru($date));
                $em->flush();
                $this->addFlash('success', 'Pomiar tętna został zapisany.');
                return $this->redirectToRoute('app_mock_edit', ['kind' => 'tetno']);
            }
            return $this->render('mock/add.html.twig', ['kind' => $kind, 'errors' => $errors, 'values' => $request->request->all(), 'latest' => $measurements->findOneBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC'])]);
        }
        return $this->render('mock/add.html.twig', ['kind' => $kind, 'latest' => $kind === 'tetno' ? $measurements->findOneBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC']) : null]);
    }

    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function chart(
        string $kind,
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        PomiarTetnaRepository $pomiaryTetna,
        PomiarCisnieniaRepository $pomiaryCisnienia,
    ): Response {
        $parametry = ['kind' => $kind];
        $repozytorium = $kind === 'tetno' ? $pomiaryTetna : $pomiaryCisnienia;
        $widok = WidokWykresu::rozpoznaj($request->query->get('widok'), $kind === 'cisnienie');
        $kotwica = ZakresDat::odczytajDzien($request->query->get('dzien'))
            ?? ZakresDat::odczytajDzien($request->query->get('do'))
            ?? ZakresDat::odczytajDzien($request->query->get('od'))
            ?? $repozytorium->findNajnowszaData()?->setTime(0, 0)
            ?? new \DateTimeImmutable('today');
        $zakres = $widok !== null
            ? WidokWykresu::zakres($widok, $kotwica)
            : ZakresDat::zPol($request->query->get('od'), $request->query->get('do'));
        $parametry['zakres'] = $zakres;
        $parametry['widok'] = $widok;
        $parametry['dzien'] = $kotwica->format('Y-m-d');
        $parametry['wstecz'] = $widok === null ? null : WidokWykresu::przesun($kotwica, $widok, -1)->format('Y-m-d');
        $parametry['naprzod'] = $widok === null ? null : WidokWykresu::przesun($kotwica, $widok, 1)->format('Y-m-d');
        $wsteczZakres = $widok === null ? $zakres->przesunOSwojaDlugosc(-1) : null;
        $naprzodZakres = $widok === null ? $zakres->przesunOSwojaDlugosc(1) : null;
        $parametry['wsteczOd'] = $wsteczZakres?->odPole;
        $parametry['wsteczDo'] = $wsteczZakres?->doPole;
        $parametry['naprzodOd'] = $naprzodZakres?->odPole;
        $parametry['naprzodDo'] = $naprzodZakres?->doPole;
        $pomiary = $zakres->poprawny() ? $repozytorium->findWZakresie($zakres->od, $zakres->do) : [];
        $query = $request->query->all();
        $profil = $query['profil'] ?? null;
        if (!is_string($profil) || !isset(self::PROFILE_REFERENCYJNE[$profil])) {
            $profil = self::DOMYSLNY_PROFIL;
        }

    private function parsePulse(
        Request $request
    ): array {

        $valueRaw = trim(
            $request->request->getString('pulse')
        );

        $dateRaw = trim(
            $request->request->getString('measured_at')
        );

        if ($dateRaw === '') {

            $date = trim(
                $request->request->getString(
                    'measured_date'
                )
            );

            $time = trim(
                $request->request->getString(
                    'measured_time'
                )
            );

            if ($date === '') {

                $date = trim(
                    $request->request->getString('date')
                );
            }

            if ($time === '') {

                $time = trim(
                    $request->request->getString('time')
                );
            }

            $dateRaw = $date . 'T' . $time;
        }

        $errors = [];

        $value = filter_var(
            $valueRaw,
            FILTER_VALIDATE_INT
        );

        if (
            $value === false ||
            $value < 30 ||
            $value > 250
        ) {
            $errors[] =
                'Tętno musi być liczbą całkowitą od 30 do 250 uderzeń/min.';
        }

        $date = \DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $dateRaw
        );

        $dateErrors = \DateTime::getLastErrors();

        if (
            !$date ||
            (
                $dateErrors &&
                (
                    $dateErrors['warning_count'] ||
                    $dateErrors['error_count']
                )
            ) ||
            $date->format('Y-m-d\TH:i') !== $dateRaw
        ) {

            $errors[] =
                'Podaj prawidłową datę i godzinę pomiaru.';

        } elseif ($date > new \DateTime()) {

            $errors[] =
                'Data i godzina pomiaru nie mogą przypadać w przyszłości.';
        }

        return [
            $value === false ? null : $value,
            $date ?: new \DateTime(),
            $errors
        ];
    }
}
