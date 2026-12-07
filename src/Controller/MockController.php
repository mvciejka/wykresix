<?php

namespace App\Controller;

use App\Repository\PomiarTetnaRepository;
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
    public function chart(string $kind, Request $request, PomiarTetnaRepository $pomiaryTetna): Response
    {
        $parametry = ['kind' => $kind];
        if ($kind === 'tetno') {
            // TODO: włączanie i wyłączanie poszczególnych serii danych.
            // TODO: porównanie wyników pomiarów z wartościami referencyjnymi.
            // TODO: legenda rozróżniająca serie danych.
            // TODO: aktualizacja wykresu po zmianie wyświetlanych serii lub zastosowaniu filtrów.
            $zakres = ZakresDat::zPol($request->query->get('od'), $request->query->get('do'));
            $parametry['zakres'] = $zakres;
            $parametry['wykres'] = WykresTetna::zPomiarow(
                $zakres->poprawny() ? $pomiaryTetna->findWZakresie($zakres->od, $zakres->do) : [],
            );
        }

        return $this->render('mock/chart.html.twig', $parametry);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function edit(string $kind): Response
    {
        return $this->render('mock/edit.html.twig', ['kind' => $kind]);
    }
}
