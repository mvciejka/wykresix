<?php

namespace App\Command;

use App\Dane\PomiaryTetnaPrzyklad;
use App\Entity\Uzytkownik;
use App\Repository\UzytkownikRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:dane-przykladowe',
    description: 'Tworzy konto testowe i uzupełnia wykres tętna pomiarami z listopada i grudnia.',
)]
final class DanePrzykladoweCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UzytkownikRepository $uzytkownicy,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->environment === 'prod') {
            $io->error('Przykładowych danych nie wolno wgrywać w środowisku produkcyjnym.');

            return Command::FAILURE;
        }

        $rok = PomiaryTetnaPrzyklad::rok(new \DateTimeImmutable('today'));
        $pomiary = PomiaryTetnaPrzyklad::pomiary($rok);
        $uzytkownik = $this->konto();
        $this->zapiszPomiary($uzytkownik, $pomiary);

        $pierwszy = $pomiary[0]['data'];
        $ostatni = $pomiary[array_key_last($pomiary)]['data'];
        $io->success(sprintf(
            'Konto %s jest gotowe. Hasło: %s. Zapisano %d pomiarów tętna od %s do %s.',
            PomiaryTetnaPrzyklad::EMAIL,
            PomiaryTetnaPrzyklad::HASLO,
            count($pomiary),
            $pierwszy->format('Y-m-d'),
            $ostatni->format('Y-m-d'),
        ));

        return Command::SUCCESS;
    }

    private function konto(): Uzytkownik
    {
        $uzytkownik = $this->uzytkownicy->loadUserByIdentifier(PomiaryTetnaPrzyklad::EMAIL)
            ?? (new Uzytkownik())
                ->setEmail(PomiaryTetnaPrzyklad::EMAIL)
                ->setImie('Test')
                ->setNazwisko('Mopa')
                ->setRola('ROLE_USER');
        $uzytkownik
            ->setStatusKonta('aktywne')
            ->setHasloHash($this->hasher->hashPassword($uzytkownik, PomiaryTetnaPrzyklad::HASLO));
        $this->em->persist($uzytkownik);
        $this->em->flush();

        return $uzytkownik;
    }

    /**
     * @param list<array{tetno: int, data: \DateTimeImmutable}> $pomiary
     */
    private function zapiszPomiary(Uzytkownik $uzytkownik, array $pomiary): void
    {
        $this->em->getConnection()->transactional(function (Connection $polaczenie) use ($uzytkownik, $pomiary): void {
            $od = $pomiary[0]['data']->format('Y-m-d 00:00:00');
            $do = $pomiary[array_key_last($pomiary)]['data']->format('Y-m-d 23:59:59');
            $polaczenie->executeStatement(
                'DELETE FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ?',
                [$uzytkownik->getId(), $od, $do],
            );
            foreach ($pomiary as $pomiar) {
                $polaczenie->insert('pomiar_tetna', [
                    'uzytkownik_id' => $uzytkownik->getId(),
                    'tetno' => $pomiar['tetno'],
                    'data_pomiaru' => $pomiar['data']->format('Y-m-d H:i:s'),
                ]);
            }
        });
    }
}
