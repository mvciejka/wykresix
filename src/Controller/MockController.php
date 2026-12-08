<?php

namespace App\Controller;

use App\Entity\PomiarTetna;
use App\Entity\Uzytkownik;
use App\Repository\PomiarTetnaRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MockController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(#[CurrentUser] Uzytkownik $user, PomiarTetnaRepository $measurements): Response
    {
        return $this->render('mock/home.html.twig', ['pulseCount' => $measurements->count(['uzytkownik_id' => $user->getId()])]);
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
                $measurement = (new PomiarTetna())->setUzytkownikId($user->getId())->setTetno($value)->setDataPomiaru($date);
                $em->persist($measurement);
                $em->flush();
                $this->addFlash('success', 'Pomiar tętna został zapisany.');
                return $this->redirectToRoute('app_mock_edit', ['kind' => 'tetno']);
            }
            return $this->render('mock/add.html.twig', ['kind' => $kind, 'errors' => $errors, 'values' => $request->request->all(), 'latest' => $measurements->findOneBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC'])]);
        }
        return $this->render('mock/add.html.twig', ['kind' => $kind, 'latest' => $kind === 'tetno' ? $measurements->findOneBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC']) : null]);
    }

    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET'])]
    public function chart(string $kind, #[CurrentUser] Uzytkownik $user, PomiarTetnaRepository $measurements): Response
    {
        $rows = $kind === 'tetno' ? $measurements->findBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'ASC']) : [];
        return $this->render('mock/chart.html.twig', ['kind' => $kind, 'measurements' => $rows]);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind' => 'cisnienie|tetno'], methods: ['GET', 'POST'])]
    public function edit(string $kind, Request $request, #[CurrentUser] Uzytkownik $user, PomiarTetnaRepository $measurements, EntityManagerInterface $em): Response
    {
        if ($kind === 'tetno' && $request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('pulse_'.$request->request->get('action').'_'.(string) $request->request->get('id'), (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Nieprawidłowy token formularza.');
            }
            $measurement = $measurements->findOneBy(['id' => (int) $request->request->get('id'), 'uzytkownik_id' => $user->getId()]);
            if (!$measurement) throw $this->createNotFoundException();
            if ($request->request->get('action') === 'delete') {
                $em->remove($measurement); $em->flush(); $this->addFlash('success', 'Pomiar został usunięty.');
            } else {
                [$value, $date, $errors] = $this->parsePulse($request);
                if ($errors) return $this->render('mock/edit.html.twig', ['kind' => $kind, 'measurements' => $measurements->findBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC']), 'errors' => $errors, 'invalidId' => (int) $request->request->get('id')]);
                $measurement->setTetno($value)->setDataPomiaru($date); $em->flush(); $this->addFlash('success', 'Pomiar został zaktualizowany.');
            }
            return $this->redirectToRoute('app_mock_edit', ['kind' => 'tetno']);
        }
        return $this->render('mock/edit.html.twig', ['kind' => $kind, 'measurements' => $kind === 'tetno' ? $measurements->findBy(['uzytkownik_id' => $user->getId()], ['data_pomiaru' => 'DESC']) : []]);
    }

    private function parsePulse(Request $request): array
    {
        $valueRaw = trim((string) $request->request->get('pulse'));
        $dateRaw = trim((string) $request->request->get('measured_at'));
        if ($dateRaw === '') $dateRaw = trim((string) $request->request->get('measured_date')).'T'.trim((string) $request->request->get('measured_time'));
        $errors = [];
        $value = filter_var($valueRaw, FILTER_VALIDATE_INT);
        if ($value === false || $value < 30 || $value > 250) $errors[] = 'Tętno musi być liczbą całkowitą od 30 do 250 uderzeń/min.';
        $date = \DateTime::createFromFormat('!Y-m-d\\TH:i', $dateRaw);
        $dateErrors = \DateTime::getLastErrors();
        if (!$date || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $date->format('Y-m-d\\TH:i') !== $dateRaw) {
            $errors[] = 'Podaj prawidłową datę i godzinę pomiaru.';
        } elseif ($date > new \DateTime()) {
            $errors[] = 'Data i godzina pomiaru nie mogą przypadać w przyszłości.';
        }
        return [$value === false ? null : $value, $date ?: new \DateTime(), $errors];
    }
}
