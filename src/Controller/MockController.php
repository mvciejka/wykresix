<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
use App\Pomiary\FiltryPomiarow;
use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarRepository;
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

    public function __construct(
        private readonly PomiarTetnaRepository $pomiaryTetna,
        private readonly PomiarCisnieniaRepository $pomiaryCisnienia,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(#[CurrentUser] Uzytkownik $user): Response
    {
        $wlasciciel = ['uzytkownik_id' => $user->getId()];

        return $this->render('mock/home.html.twig', ['liczbyPomiarow' => [
            'tetno' => $this->pomiaryTetna->count($wlasciciel),
            'cisnienie' => $this->pomiaryCisnienia->count($wlasciciel),
        ]]);
    }

    #[Route('/pomiary/{kind}/dodaj', name: 'app_mock_add', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function add(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $filtry = FiltryPomiarow::zZapytania($kind, $request->query->all());
        $now = DanePomiaru::teraz();
        $values = ['measured_date' => $now->format('Y-m-d'), 'measured_time' => $now->format('H:i')];
        $errors = [];
        if ($request->isMethod('POST')) {
            $dane = $request->request->all();
            $this->sprawdzToken($kind, 'add', $dane);
            $wynik = DanePomiaru::sprawdz($kind, $dane);
            if ($wynik['errors'] === []) {
                $pomiar = $kind === 'tetno' ? new PomiarTetna() : new PomiarCisnienia();
                $pomiar->setUzytkownikId($user->getId());
                DanePomiaru::zapiszWartosci($pomiar, $wynik['values'], $wynik['date']);
                $em->persist($pomiar);
                $em->flush();
                $this->addFlash('success', 'Pomiar został zapisany.');

                return $this->redirectToRoute('app_mock_edit', ['kind' => $kind] + $filtry->parametry(), Response::HTTP_SEE_OTHER);
            }
            $values = $wynik['values'];
            $errors = $wynik['errors'];
        }

        return $this->render('mock/add.html.twig', [
            'kind' => $kind,
            'pola' => DanePomiaru::pola($kind),
            'values' => $values,
            'errors' => $errors,
            'filtry' => $filtry,
            'now' => $now,
            'latest' => $this->repozytorium($kind)->findOneBy(
                ['uzytkownik_id' => $user->getId()],
                ['data_pomiaru' => 'DESC', 'id' => 'DESC'],
            ),
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function chart(string $kind, Request $request): Response
    {
        $parametry = ['kind' => $kind];
        $repozytorium = $this->repozytorium($kind);
        $query = $request->query->all();
        $widok = WidokWykresu::rozpoznaj($query['widok'] ?? null, $kind === 'cisnienie');
        $kotwica = ZakresDat::odczytajDzien($query['dzien'] ?? null)
            ?? ZakresDat::odczytajDzien($query['do'] ?? null)
            ?? ZakresDat::odczytajDzien($query['od'] ?? null)
            ?? $repozytorium->findNajnowszaData()?->setTime(0, 0)
            ?? DanePomiaru::teraz()->setTime(0, 0);
        $filtry = FiltryPomiarow::zZapytania($kind, $query, $widok === null ? null : WidokWykresu::zakres($widok, $kotwica));
        $zakres = $filtry->zakres;
        $parametry['filtry'] = $filtry;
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
        $pomiary = $filtry->poprawne() ? $repozytorium->findWZakresie($zakres->od, $zakres->do, $filtry->granice) : [];
        $profil = $query['profil'] ?? null;
        if (!is_string($profil) || !isset(self::PROFILE_REFERENCYJNE[$profil])) {
            $profil = self::DOMYSLNY_PROFIL;
        }

        $referencje = self::PROFILE_REFERENCYJNE[$profil][$kind];
        $serie = array_keys($referencje);
        $przelaczniki = [...$serie, ...array_map(static fn (string $id): string => 'ref_'.$id, $serie)];
        $parametry['profile'] = self::PROFILE_REFERENCYJNE;
        $parametry['profil'] = $profil;
        $parametry['domyslnyProfil'] = self::DOMYSLNY_PROFIL;
        $ukryte = is_string($query['ukryte'] ?? null) ? explode(',', $query['ukryte']) : [];
        $parametry['ukryte'] = array_values(array_intersect($przelaczniki, $ukryte));
        $parametry['referencje'] = $referencje;
        $parametry['serie'] = $kind === 'tetno'
            ? ['pulse' => WykresTetna::zPomiarow($pomiary, $widok, array_values($referencje))]
            : WykresCisnienia::zPomiarow($pomiary, $widok, array_values($referencje));

        return $this->render('mock/chart.html.twig', $parametry);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function edit(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $repozytorium = $this->repozytorium($kind);
        $filtry = FiltryPomiarow::zZapytania($kind, $request->query->all());
        $errors = [];
        $values = [];
        $invalidId = null;
        if ($request->isMethod('POST')) {
            $dane = $request->request->all();
            $id = filter_var($dane['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $action = $dane['action'] ?? null;
            if ($id === false || !in_array($action, ['update', 'delete'], true)) {
                throw $this->createAccessDeniedException('Nieprawidłowa operacja.');
            }
            $this->sprawdzToken($kind, $action.'_'.$id, $dane);
            $pomiar = $repozytorium->findOneBy(['id' => $id, 'uzytkownik_id' => $user->getId()]);
            if ($pomiar === null) {
                throw $this->createNotFoundException();
            }

            if ($action === 'delete') {
                $em->remove($pomiar);
            } else {
                $wynik = DanePomiaru::sprawdz($kind, $dane);
                $errors = $wynik['errors'];
                $values = $wynik['values'];
                $invalidId = $id;
                if ($errors === []) {
                    DanePomiaru::zapiszWartosci($pomiar, $values, $wynik['date']);
                }
            }

            if ($errors === []) {
                $em->flush();
                $this->addFlash('success', $action === 'delete' ? 'Pomiar został usunięty.' : 'Pomiar został zaktualizowany.');

                return $this->redirectToRoute('app_mock_edit', ['kind' => $kind] + $filtry->parametry(), Response::HTTP_SEE_OTHER);
            }
        }

        $zakres = $filtry->zakres;
        $pomiary = $filtry->poprawne() ? $repozytorium->findWZakresie($zakres->od, $zakres->do, $filtry->granice) : [];

        return $this->render('mock/edit.html.twig', [
            'kind' => $kind,
            'filtry' => $filtry,
            'pola' => DanePomiaru::pola($kind),
            'measurements' => array_reverse($pomiary),
            'errors' => $errors,
            'values' => $values,
            'invalidId' => $invalidId,
            'now' => DanePomiaru::teraz(),
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function repozytorium(string $kind): PomiarRepository
    {
        return $kind === 'tetno' ? $this->pomiaryTetna : $this->pomiaryCisnienia;
    }

    private function sprawdzToken(string $kind, string $operacja, array $dane): void
    {
        $prefix = $kind === 'tetno' ? 'pulse_' : 'pressure_';
        if (!$this->isCsrfTokenValid($prefix.$operacja, DanePomiaru::tekst($dane['_token'] ?? null))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token formularza.');
        }
    }
}
