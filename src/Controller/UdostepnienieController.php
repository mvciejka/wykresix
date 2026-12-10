<?php

namespace App\Controller;

use App\Entity\Udostepnienie;
use App\Entity\Uzytkownik;
use App\Repository\UdostepnienieRepository;
use App\Repository\UzytkownikRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[IsGranted('ROLE_USER')]
#[Route('/udostepnienia')]
final class UdostepnienieController extends AbstractController
{
    #[Route('', name: 'app_udostepnienia', methods: ['GET'])]
    public function index(
        #[CurrentUser] Uzytkownik $user,
        UdostepnienieRepository $repo
    ): Response {
        return $this->render('udostepnienie/index.html.twig', [
            'moje' => $repo->mojeUdostepnienia($user->getId()),
            'otrzymane' => $repo->otrzymaneUdostepnienia(
                $user->getId()
            )
        ]);
    }

    #[Route('/dodaj', name: 'app_udostepnienie_dodaj',
        methods: ['POST'])]
    public function dodaj(
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        UzytkownikRepository $users,
        UdostepnienieRepository $repo,
        EntityManagerInterface $em
    ): Response {
        if (!$this->isCsrfTokenValid(
            'udostepnij',
            $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException(
                'Nieprawidłowy token bezpieczeństwa.'
            );
        }

        if ($request->request->get('zgoda') !== '1') {
            $this->addFlash(
                'error',
                'Musisz wyrazić zgodę na udostępnienie wyników.'
            );

            return $this->redirectToRoute('app_udostepnienia');
        }

        $email = Uzytkownik::normalizeEmail(
            $request->request->get('email', '')
        );

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->addFlash('error', 'Podaj poprawny adres e-mail.');

            return $this->redirectToRoute('app_udostepnienia');
        }

        $odbiorca = $users->findOneBy([
            'email' => $email,
            'status_konta' => 'aktywne'
        ]);

        if (!$odbiorca || $odbiorca->getId() === $user->getId()) {
            $this->addFlash(
                'error',
                'Nie można udostępnić wyników wskazanemu odbiorcy.'
            );

            return $this->redirectToRoute('app_udostepnienia');
        }

        $udostepnienie = $repo->findOneBy([
            'wlasciciel_id' => $user->getId(),
            'odbiorca_id' => $odbiorca->getId()
        ]);

        if (!$udostepnienie) {
            $udostepnienie = new Udostepnienie();
            $udostepnienie->setWlascicielId($user->getId());
            $udostepnienie->setOdbiorcaId($odbiorca->getId());
        }

        if (!$udostepnienie->czyAktywna()) {
            $udostepnienie->udzielZgody();
        }

        $em->persist($udostepnienie);

        try {
            $em->flush();
        } catch (UniqueConstraintViolationException $e) {
            $this->addFlash(
                'error',
                'Udostępnienie już istnieje. Odśwież stronę.'
            );

            return $this->redirectToRoute('app_udostepnienia');
        }

        $this->addFlash(
            'success',
            'Wyniki zostały udostępnione.'
        );

        return $this->redirectToRoute('app_udostepnienia');
    }

    #[Route('/{id}/cofnij', name: 'app_udostepnienie_cofnij',
        requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cofnij(
        int $id,
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        UdostepnienieRepository $repo,
        EntityManagerInterface $em
    ): Response {
        if (!$this->isCsrfTokenValid(
            'cofnij_'.$id,
            $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException();
        }

        $udostepnienie = $repo->findOneBy([
            'id' => $id,
            'wlasciciel_id' => $user->getId()
        ]);

        if (!$udostepnienie) {
            throw $this->createNotFoundException(
                'Nie znaleziono udostępnienia.'
            );
        }

        if ($udostepnienie->czyAktywna()) {
            $udostepnienie->cofnijZgode();
            $em->flush();
        }

        $this->addFlash(
            'success',
            'Dostęp do wyników został cofnięty.'
        );

        return $this->redirectToRoute('app_udostepnienia');
    }

    #[Route('/wyniki/{id}', name: 'app_udostepnienie_wyniki',
        requirements: ['id' => '\d+'], methods: ['GET'])]
    public function wyniki(
        int $id,
        #[CurrentUser] Uzytkownik $user,
        UdostepnienieRepository $repo,
        UzytkownikRepository $users
    ): Response {
        if (!$repo->maDostep($id, $user->getId())) {
            throw $this->createAccessDeniedException(
                'Nie masz zgody na wyświetlanie tych wyników.'
            );
        }

        $wlasciciel = $users->find($id);

        if (!$wlasciciel) {
            throw $this->createNotFoundException();
        }

        return $this->render('udostepnienie/wyniki.html.twig', [
            'wlasciciel' => $wlasciciel,
            'cisnienie' => $repo->pobierzWyniki(
                $id, $user->getId(), 'cisnienie'
            ),
            'tetno' => $repo->pobierzWyniki(
                $id, $user->getId(), 'tetno'
            )
        ]);
    }
}
