<?php

namespace App\Tests;

use App\Entity\Uzytkownik;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class MockPagesTest extends WebTestCase
{
    public function testEditAndExportExistForPressureAndPulse(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement("DELETE FROM uzytkownik WHERE email = 'mock-pages@example.com'");
        $user = (new Uzytkownik())->setEmail('mock-pages@example.com')->setImie('Mock')->setNazwisko('')->setRola('ROLE_USER')->setStatusKonta('aktywne');
        $user->setHasloHash(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Podglad-2026'));
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $home = $client->getResponse()->getContent();
        self::assertSame(2, substr_count($home, 'Edycja pomiarów'));
        self::assertSame(2, substr_count($home, 'Eksportuj pomiary'));
        self::assertSelectorExists('a[href="/pomiary/cisnienie/edycja"]');
        self::assertSelectorExists('a[href="/pomiary/tetno/edycja"]');
        self::assertSelectorExists('a[href="/samples/pomiary-cisnienia.csv"][download="pomiary-cisnienia.csv"]');
        self::assertSelectorExists('a[href="/samples/pomiary-tetna.csv"][download="pomiary-tetna.csv"]');

        $client->request('GET', '/pomiary/cisnienie/edycja');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Edycja ciśnienia');
        self::assertSelectorTextContains('body', 'mmHg');

        $client->request('GET', '/pomiary/tetno/edycja');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Edycja tętna');
        self::assertSelectorTextContains('body', 'uderzenia/min');
        self::assertStringNotContainsString('mmHg', $client->getResponse()->getContent());

        $client->request('GET', '/pomiary/inne/edycja');
        self::assertResponseStatusCodeSame(404);
    }
}
