<?php

namespace App\Controller;

use App\Repository\PomiarCisnieniaRepository;
use App\Repository\PomiarTetnaRepository;
use App\Wykres\WidokWykresu;
use App\Wykres\WykresCisnienia;
use App\Wykres\WykresTetna;
use App\Wykres\ZakresDat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MockController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('mock/home.html.twig');
    }

    #[Route('/pomiary/{kind}/dodaj', name: 'app_mock_add', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function add(string $kind): Response
    {
        return $this->render('mock/add.html.twig', ['kind' => $kind]);
    }

    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function chart(
        string $kind,
        Request $request,
        PomiarTetnaRepository $pomiaryTetna,
        PomiarCisnieniaRepository $pomiaryCisnienia,
    ): Response {
        $parametry = ['kind' => $kind];
        $repozytorium = $kind === 'tetno' ? $pomiaryTetna : $pomiaryCisnienia;
        // TODO: porównanie wyników pomiarów z wartościami referencyjnymi.
        // TODO: legenda rozróżniająca serie danych.
        // TODO: aktualizacja wykresu po zmianie wyświetlanych serii lub zastosowaniu filtrów.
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
        $parametry['serie'] = $kind === 'tetno'
            ? ['pulse' => WykresTetna::zPomiarow($pomiary, $widok)]
            : WykresCisnienia::zPomiarow($pomiary, $widok);

        return $this->render('mock/chart.html.twig', $parametry);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function edit(string $kind): Response
    {
        return $this->render('mock/edit.html.twig', ['kind' => $kind]);
    }
}
