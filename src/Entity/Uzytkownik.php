<?php

namespace App\Entity;

use App\Repository\UzytkownikRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UzytkownikRepository::class)]
#[UniqueEntity(fields: ['email'], message: 'Ten adres e-mail jest już używany.')]
class Uzytkownik implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Podaj imię.')]
    #[Assert\Length(max: 255, maxMessage: 'Imię może mieć najwyżej 255 znaków.')]
    private ?string $imie = null;

    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255, maxMessage: 'Nazwisko może mieć najwyżej 255 znaków.')]
    private ?string $nazwisko = null;

    // Nullable only for accounts created before e-mail authentication was introduced.
    #[ORM\Column(length: 254, unique: true, nullable: true)]
    #[Assert\NotBlank(message: 'Podaj adres e-mail.')]
    #[Assert\Email(message: 'Podaj poprawny adres e-mail.')]
    #[Assert\Length(max: 254, maxMessage: 'Adres e-mail jest zbyt długi.')]
    private ?string $email = null;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $resetTokenHash = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resetExpiresAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resetRequestedAt = null;

    #[ORM\Column(length: 255)]
    private ?string $haslo_hash = null;

    #[ORM\Column(length: 255)]
    private ?string $rola = null;

    #[ORM\Column(length: 255)]
    private ?string $status_konta = null;

    #[ORM\Column(options: ['default' => 75])]
    private int $referencja_tetna = 75;

    #[ORM\Column(options: ['default' => 120])]
    private int $referencja_skurczowa = 120;

    #[ORM\Column(options: ['default' => 80])]
    private int $referencja_rozkurczowa = 80;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public static function normalizeEmail(string $email): string
    {
        $email = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\s]+/u', '', $email) ?? '';

        return mb_strtolower($email, 'UTF-8');
    }

    public function setEmail(string $email): static
    {
        $this->email = self::normalizeEmail($email);

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?? 'legacy:'.$this->id;
    }

    public function getPassword(): ?string
    {
        return $this->haslo_hash;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function __serialize(): array
    {
        $data = (array) $this;
        // Symfony can detect a changed password without storing its hash in the session.
        $data["\0".self::class."\0haslo_hash"] = hash('crc32c', $this->haslo_hash ?? '');
        $data["\0".self::class."\0resetTokenHash"] = null;

        return $data;
    }

    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getImie(): ?string
    {
        return $this->imie;
    }

    public function setImie(string $imie): static
    {
        $this->imie = $imie;

        return $this;
    }

    public function getNazwisko(): ?string
    {
        return $this->nazwisko;
    }

    public function setNazwisko(string $nazwisko): static
    {
        $this->nazwisko = $nazwisko;

        return $this;
    }

    public function getHasloHash(): ?string
    {
        return $this->haslo_hash;
    }

    public function setHasloHash(string $haslo_hash): static
    {
        $this->haslo_hash = $haslo_hash;

        return $this;
    }

    public function getRola(): ?string
    {
        return $this->rola;
    }

    public function setRola(string $rola): static
    {
        $this->rola = $rola;

        return $this;
    }

    public function getStatusKonta(): ?string
    {
        return $this->status_konta;
    }

    public function setStatusKonta(string $status_konta): static
    {
        $this->status_konta = $status_konta;

        return $this;
    }

    public function getReferencjaTetna(): int
    {
        return $this->referencja_tetna;
    }

    public function setReferencjaTetna(int $referencja_tetna): static
    {
        $this->referencja_tetna = $referencja_tetna;

        return $this;
    }

    public function getReferencjaSkurczowa(): int
    {
        return $this->referencja_skurczowa;
    }

    public function setReferencjaSkurczowa(int $referencja_skurczowa): static
    {
        $this->referencja_skurczowa = $referencja_skurczowa;

        return $this;
    }

    public function getReferencjaRozkurczowa(): int
    {
        return $this->referencja_rozkurczowa;
    }

    public function setReferencjaRozkurczowa(int $referencja_rozkurczowa): static
    {
        $this->referencja_rozkurczowa = $referencja_rozkurczowa;

        return $this;
    }

    /**
     * @return array<string, int>
     */
    public function referencjeWykresu(string $rodzaj): array
    {
        return $rodzaj === 'tetno'
            ? ['pulse' => $this->referencja_tetna]
            : ['systolic' => $this->referencja_skurczowa, 'diastolic' => $this->referencja_rozkurczowa];
    }
}
