<?php

namespace App\Controller;

use App\Entity\PomiarCisnienia;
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
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[IsGranted('ROLE_USER')]
final class MockController extends AbstractController
{
    private const DOMYSLNY_PROFIL = 'sredni';

    private const PROFILE_REFERENCYJNE = [
        'mlody' => [
            'etykieta' => 'Osoba młoda',
            'tetno' => [
                'pulse' => 70
            ],
            'cisnienie' => [
                'systolic' => 115,
                'diastolic' => 75
            ],
        ],
        'sredni' => [
            'etykieta' => 'Osoba w średnim wieku',
            'tetno' => [
                'pulse' => 75
            ],
            'cisnienie' => [
                'systolic' => 120,
                'diastolic' => 80
            ],
        ],
        'starszy' => [
            'etykieta' => 'Osoba starsza',
            'tetno' => [
                'pulse' => 80
            ],
            'cisnienie' => [
                'systolic' => 125,
                'diastolic' => 85
            ],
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

    #[Route(
        '/pomiary/{kind}/dodaj',
        name: 'app_mock_add',
        requirements: ['kind' => 'cisnienie|tetno'],
        methods: ['GET', 'POST']
    )]
    public function add(
        string $kind,
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        EntityManagerInterface $em
    ): Response {

        $pulse = $kind === 'tetno';

        $repository = $em->getRepository(
            $pulse
                ? PomiarTetna::class
                : PomiarCisnienia::class
        );

        $last = $repository->findOneBy(
            [
                'uzytkownik_id' => $user->getId()
            ],
            [
                'data_pomiaru' => 'DESC',
                'id' => 'DESC'
            ]
        );

        $now = new \DateTime();

        $values = [
            'date' => $now->format('Y-m-d'),
            'time' => $now->format('H:i'),
            'sys' => '',
            'dia' => '',
            'pulse' => '',
            'measured_at' => $now->format('Y-m-d\TH:i'),
            'measured_date' => $now->format('Y-m-d'),
            'measured_time' => $now->format('H:i')
        ];

        $errors = [];

        if ($request->isMethod('POST')) {

            $token = $request->request->getString('_token');

            $validToken = $this->isCsrfTokenValid(
                'measurement_' . $kind . '_new',
                $token
            );

            if ($pulse) {
                $validToken = $validToken ||
                    $this->isCsrfTokenValid(
                        'pulse_add',
                        $token
                    );
            }

            if (!$validToken) {
                throw $this->createAccessDeniedException(
                    'Nieprawidłowy token bezpieczeństwa.'
                );
            }

            foreach ($values as $key => $value) {
                $values[$key] =
                    $request->request->getString($key);
            }

            if ($pulse) {

                [$value, $date, $errors] =
                    $this->parsePulse($request);

                if (empty($errors)) {

                    $measurement = new PomiarTetna();

                    $measurement->setUzytkownikId(
                        $user->getId()
                    );

                    $measurement->setTetno($value);

                    $measurement->setDataPomiaru($date);

                    $em->persist($measurement);
                    $em->flush();

                    $this->addFlash(
                        'success',
                        'Pomiar tętna został pomyślnie zapisany.'
                    );

                    return $this->redirectToRoute(
                        'app_mock_edit',
                        ['kind' => 'tetno']
                    );
                }

            } else {

                $rawDate =
                    $values['date'] . ' ' . $values['time'];

                $date = \DateTime::createFromFormat(
                    '!Y-m-d H:i',
                    $rawDate
                );

                if (
                    !$date ||
                    $date->format('Y-m-d H:i') !== $rawDate ||
                    $date > new \DateTime()
                ) {
                    $errors[] =
                        'Podaj poprawną datę i godzinę pomiaru, nie z przyszłości.';
                }

                $sys = filter_var(
                    $values['sys'],
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 40,
                            'max_range' => 300
                        ]
                    ]
                );

                $dia = filter_var(
                    $values['dia'],
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 20,
                            'max_range' => 200
                        ]
                    ]
                );

                if ($sys === false) {
                    $errors[] =
                        'Ciśnienie skurczowe musi być liczbą całkowitą z zakresu 40–300.';
                }

                if ($dia === false) {
                    $errors[] =
                        'Ciśnienie rozkurczowe musi być liczbą całkowitą z zakresu 20–200.';
                }

                if (
                    $sys !== false &&
                    $dia !== false &&
                    $sys <= $dia
                ) {
                    $errors[] =
                        'Ciśnienie skurczowe musi być większe od rozkurczowego.';
                }

                if (empty($errors)) {

                    $measurement = new PomiarCisnienia();

                    $measurement->setUzytkownikId(
                        $user->getId()
                    );

                    $measurement->setCisnienieSkurczowe(
                        $sys
                    );

                    $measurement->setCisnienieRozkurczowe(
                        $dia
                    );

                    $measurement->setDataPomiaru($date);

                    $em->persist($measurement);
                    $em->flush();

                    $this->addFlash(
                        'success',
                        'Pomiar ciśnienia został pomyślnie zapisany.'
                    );

                    return $this->redirectToRoute(
                        'app_mock_add',
                        ['kind' => 'cisnienie']
                    );
                }
            }
        }

        return $this->render(
            'mock/add.html.twig',
            [
                'kind' => $kind,
                'last' => $last,
                'latest' => $last,
                'values' => $values,
                'errors' => $errors
            ]
        );
    }

    #[Route(
        '/pomiary/{kind}/wykres',
        name: 'app_mock_chart',
        requirements: ['kind' => 'cisnienie|tetno'],
        methods: ['GET']
    )]
    public function chart(
        string $kind,
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        PomiarTetnaRepository $pomiaryTetna,
        PomiarCisnieniaRepository $pomiaryCisnienia
    ): Response {

        $parametry = [
            'kind' => $kind
        ];

        $repozytorium = $kind === 'tetno'
            ? $pomiaryTetna
            : $pomiaryCisnienia;

        $widok = WidokWykresu::rozpoznaj(
            $request->query->get('widok'),
            $kind === 'cisnienie'
        );

        $ostatniPomiar = $repozytorium->findOneBy(
            [
                'uzytkownik_id' => $user->getId()
            ],
            [
                'data_pomiaru' => 'DESC',
                'id' => 'DESC'
            ]
        );

        $ostatniaData =
            $ostatniPomiar?->getDataPomiaru();

        $kotwica = ZakresDat::odczytajDzien(
            $request->query->get('dzien')
        )
            ?? ZakresDat::odczytajDzien(
            $request->query->get('do')
        )
            ?? ZakresDat::odczytajDzien(
            $request->query->get('od')
        )
            ?? (
            $ostatniaData
                ? \DateTimeImmutable::createFromInterface(
                $ostatniaData
            )->setTime(0, 0)
                : new \DateTimeImmutable('today')
            );

        $zakres = $widok !== null
            ? WidokWykresu::zakres(
                $widok,
                $kotwica
            )
            : ZakresDat::zPol(
                $request->query->get('od'),
                $request->query->get('do')
            );

        $parametry['zakres'] = $zakres;

        $parametry['widok'] = $widok;

        $parametry['dzien'] =
            $kotwica->format('Y-m-d');

        $parametry['wstecz'] = $widok === null
            ? null
            : WidokWykresu::przesun(
                $kotwica,
                $widok,
                -1
            )->format('Y-m-d');

        $parametry['naprzod'] = $widok === null
            ? null
            : WidokWykresu::przesun(
                $kotwica,
                $widok,
                1
            )->format('Y-m-d');

        $wsteczZakres = $widok === null
            ? $zakres->przesunOSwojaDlugosc(-1)
            : null;

        $naprzodZakres = $widok === null
            ? $zakres->przesunOSwojaDlugosc(1)
            : null;

        $parametry['wsteczOd'] =
            $wsteczZakres?->odPole;

        $parametry['wsteczDo'] =
            $wsteczZakres?->doPole;

        $parametry['naprzodOd'] =
            $naprzodZakres?->odPole;

        $parametry['naprzodDo'] =
            $naprzodZakres?->doPole;

        $pomiary = [];

        if ($zakres->poprawny()) {

            $qb = $repozytorium
                ->createQueryBuilder('p')
                ->andWhere('p.uzytkownik_id = :owner')
                ->setParameter(
                    'owner',
                    $user->getId()
                )
                ->orderBy(
                    'p.data_pomiaru',
                    'ASC'
                )
                ->addOrderBy(
                    'p.id',
                    'ASC'
                );

            if ($zakres->od !== null) {

                $qb->andWhere(
                    'p.data_pomiaru >= :od'
                )->setParameter(
                    'od',
                    $zakres->od
                );
            }

            if ($zakres->do !== null) {

                $qb->andWhere(
                    'p.data_pomiaru <= :do'
                )->setParameter(
                    'do',
                    $zakres->do
                );
            }

            $pomiary = $qb
                ->getQuery()
                ->getResult();
        }

        $query = $request->query->all();

        $profil = $query['profil'] ?? null;

        if (
            !is_string($profil) ||
            !isset(self::PROFILE_REFERENCYJNE[$profil])
        ) {
            $profil = self::DOMYSLNY_PROFIL;
        }

        $referencje =
            self::PROFILE_REFERENCYJNE[$profil][$kind];

        $serie = array_keys($referencje);

        $parametry['profile'] =
            self::PROFILE_REFERENCYJNE;

        $parametry['profil'] = $profil;

        $parametry['domyslnyProfil'] =
            self::DOMYSLNY_PROFIL;

        $ukryte = is_string(
            $query['ukryte'] ?? null
        )
            ? explode(',', $query['ukryte'])
            : [];

        $parametry['ukryte'] = array_values(
            array_intersect(
                $serie,
                $ukryte
            )
        );

        $parametry['referencje'] =
            $referencje;

        $parametry['serie'] = $kind === 'tetno'
            ? [
                'pulse' => WykresTetna::zPomiarow(
                    $pomiary,
                    $widok,
                    array_values($referencje)
                )
            ]
            : WykresCisnienia::zPomiarow(
                $pomiary,
                $widok,
                array_values($referencje)
            );

        return $this->render(
            'mock/chart.html.twig',
            $parametry
        );
    }

    #[Route(
        '/pomiary/{kind}/edycja',
        name: 'app_mock_edit',
        requirements: ['kind' => 'cisnienie|tetno'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        string $kind,
        Request $request,
        #[CurrentUser] Uzytkownik $user,
        EntityManagerInterface $em
    ): Response {

        $pulse = $kind === 'tetno';

        $repository = $em->getRepository(
            $pulse
                ? PomiarTetna::class
                : PomiarCisnienia::class
        );

        $errors = [];

        $invalidId = null;

        if ($request->isMethod('POST')) {

            $id = $request->request->getInt('id');

            $action = $request->request->getString(
                'action'
            );

            $token = $request->request->getString(
                '_token'
            );

            if (
                $id <= 0 ||
                !in_array(
                    $action,
                    ['update', 'delete'],
                    true
                )
            ) {
                throw $this->createAccessDeniedException(
                    'Nieprawidłowa operacja.'
                );
            }

            $prefix = $pulse
                ? 'pulse'
                : 'pressure';

            if (!$this->isCsrfTokenValid(
                $prefix . '_' . $action . '_' . $id,
                $token
            )) {
                throw $this->createAccessDeniedException(
                    'Nieprawidłowy token formularza.'
                );
            }

            $measurement = $repository->findOneBy(
                [
                    'id' => $id,
                    'uzytkownik_id' => $user->getId()
                ]
            );

            if (!$measurement) {
                throw $this->createNotFoundException(
                    'Nie znaleziono pomiaru.'
                );
            }

            if ($action === 'delete') {

                $em->remove($measurement);
                $em->flush();

                $this->addFlash(
                    'success',
                    'Pomiar został pomyślnie usunięty.'
                );

                return $this->redirectToRoute(
                    'app_mock_edit',
                    ['kind' => $kind]
                );
            }

            if ($pulse) {

                [$value, $date, $errors] =
                    $this->parsePulse($request);

                if (empty($errors)) {

                    $measurement->setTetno($value);

                    $measurement->setDataPomiaru(
                        $date
                    );
                }

            } else {

                $sys = filter_var(
                    $request->request->getString('sys'),
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 40,
                            'max_range' => 300
                        ]
                    ]
                );

                $dia = filter_var(
                    $request->request->getString('dia'),
                    FILTER_VALIDATE_INT,
                    [
                        'options' => [
                            'min_range' => 20,
                            'max_range' => 200
                        ]
                    ]
                );

                $dateRaw =
                    $request->request->getString('date')
                    . ' ' .
                    $request->request->getString('time');

                $date = \DateTime::createFromFormat(
                    '!Y-m-d H:i',
                    $dateRaw
                );

                if (
                    !$date ||
                    $date->format('Y-m-d H:i') !== $dateRaw ||
                    $date > new \DateTime()
                ) {
                    $errors[] =
                        'Podaj poprawną datę i godzinę pomiaru.';
                }

                if ($sys === false) {
                    $errors[] =
                        'Nieprawidłowe ciśnienie skurczowe.';
                }

                if ($dia === false) {
                    $errors[] =
                        'Nieprawidłowe ciśnienie rozkurczowe.';
                }

                if (
                    $sys !== false &&
                    $dia !== false &&
                    $sys <= $dia
                ) {
                    $errors[] =
                        'Ciśnienie skurczowe musi być większe od rozkurczowego.';
                }

                if (empty($errors)) {

                    $measurement->setCisnienieSkurczowe(
                        $sys
                    );

                    $measurement->setCisnienieRozkurczowe(
                        $dia
                    );

                    $measurement->setDataPomiaru(
                        $date
                    );
                }
            }

            if (empty($errors)) {

                $em->flush();

                $this->addFlash(
                    'success',
                    'Zmiany zostały pomyślnie zapisane.'
                );

                return $this->redirectToRoute(
                    'app_mock_edit',
                    ['kind' => $kind]
                );
            }

            $invalidId = $id;
        }

        $measurements = $repository->findBy(
            [
                'uzytkownik_id' => $user->getId()
            ],
            [
                'data_pomiaru' => 'DESC',
                'id' => 'DESC'
            ]
        );

        return $this->render(
            'mock/edit.html.twig',
            [
                'kind' => $kind,
                'measurements' => $measurements,
                'errors' => $errors,
                'invalidId' => $invalidId
            ]
        );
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
