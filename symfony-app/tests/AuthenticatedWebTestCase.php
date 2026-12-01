<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class AuthenticatedWebTestCase extends WebTestCase
{
    protected function createAuthenticatedClient(string $email): KernelBrowser
    {
        $client = static::createClient();

        $user = static::getContainer()
            ->get('doctrine')
            ->getRepository(User::class)
            ->findOneBy(['email' => $email]);

        self::assertInstanceOf(User::class, $user);

        $client->loginUser($user, 'main');

        return $client;
    }

    protected function createAdminClient(): KernelBrowser
    {
        return $this->createAuthenticatedClient(
            'employee01@example.test'
        );
    }
}
