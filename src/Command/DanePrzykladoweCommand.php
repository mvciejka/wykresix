<?php

namespace App\Command;

use App\Dane\PomiaryPrzyklad;
use App\Entity\Uzytkownik;
use App\Pomiary\DanePomiaru;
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
    description: 'Tworzy konto testowe i uzupełnia wykresy tętna oraz ciśnienia pomiarami z ostatnich dwóch miesięcy.',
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

        $teraz = DanePomiaru::teraz();
        $pomiary = PomiaryPrzyklad::pomiary($teraz);
        $uzytkownik = $this->konto();
        $this->zapiszPomiary($uzytkownik, $pomiary, PomiaryPrzyklad::zakresZastępowany($teraz));

        $pierwszy = $pomiary[0]['data'];
        $ostatni = $pomiary[array_key_last($pomiary)]['data'];
        $io->success(sprintf(
            'Konto %s jest gotowe. Hasło: %s. Zapisano %d pomiarów tętna i %d pomiarów ciśnienia od %s do %s.',
            PomiaryPrzyklad::EMAIL,
            PomiaryPrzyklad::HASLO,
            count($pomiary),
            count($pomiary),
            $pierwszy->format('Y-m-d'),
            $ostatni->format('Y-m-d'),
        ));

        return Command::SUCCESS;
    }

    private function konto(): Uzytkownik
    {
        $uzytkownik = $this->uzytkownicy->loadUserByIdentifier(PomiaryPrzyklad::EMAIL)
            ?? (new Uzytkownik())
                ->setEmail(PomiaryPrzyklad::EMAIL)
                ->setImie('Test')
                ->setNazwisko('Mopa')
                ->setRola('ROLE_USER');
        $uzytkownik
            ->setStatusKonta('aktywne')
            ->setHasloHash($this->hasher->hashPassword($uzytkownik, PomiaryPrzyklad::HASLO));
        $this->em->persist($uzytkownik);
        $this->em->flush();

        return $uzytkownik;
    }

    /**
     * @param list<array{tetno: int, skurczowe: int, rozkurczowe: int, data: \DateTimeImmutable}> $pomiary
     * @param array{od: \DateTimeImmutable, do: \DateTimeImmutable} $zakres
     */
    private function zapiszPomiary(Uzytkownik $uzytkownik, array $pomiary, array $zakres): void
    {
        $this->em->getConnection()->transactional(function (Connection $polaczenie) use ($uzytkownik, $pomiary, $zakres): void {
            $od = $zakres['od']->format('Y-m-d H:i:s');
            $do = $zakres['do']->format('Y-m-d H:i:s');
            $parametry = [$uzytkownik->getId(), $od, $do];
            $polaczenie->executeStatement(
                'DELETE FROM pomiar_tetna WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ?',
                $parametry,
            );
            $polaczenie->executeStatement(
                'DELETE FROM pomiar_cisnienia WHERE uzytkownik_id = ? AND data_pomiaru >= ? AND data_pomiaru <= ?',
                $parametry,
            );
            foreach ($pomiary as $pomiar) {
                $data = $pomiar['data']->format('Y-m-d H:i:s');
                $polaczenie->insert('pomiar_tetna', [
                    'uzytkownik_id' => $uzytkownik->getId(),
                    'tetno' => $pomiar['tetno'],
                    'data_pomiaru' => $data,
                ]);
                $polaczenie->insert('pomiar_cisnienia', [
                    'uzytkownik_id' => $uzytkownik->getId(),
                    'cisnienie_skurczowe' => $pomiar['skurczowe'],
                    'cisnienie_rozkurczowe' => $pomiar['rozkurczowe'],
                    'data_pomiaru' => $data,
                ]);
            }
        });
    }
}
