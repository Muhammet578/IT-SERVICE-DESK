<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\AuthenticatedWebTestCase;

final class UserFormTest extends AuthenticatedWebTestCase
{
    public function testCreateFormOpens(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/users/new');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="user[name]"]');
        self::assertSelectorExists('input[name="user[email]"]');
        self::assertSelectorExists('input[name="user[plainPassword]"]');
    }

    public function testFormHasCsrfToken(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/users/new');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="user[_token]"]');
    }

    public function testInvalidUserData(): void
    {
        $client = $this->createAdminClient();

        $crawler = $client->request('GET', '/users/new');

        $form = $crawler->selectButton('Создать пользователя')->form([
            'user[name]' => '',
            'user[email]' => 'invalid-email',
            'user[plainPassword]' => '123',
        ]);

        $crawler = $client->submit($form);

        self::assertResponseStatusCodeSame(200);

        $fields = $crawler->filter(
            'form.isd-register-form .isd-register-field'
        );

        self::assertCount(3, $fields);

        self::assertStringContainsString(
            'Введите имя пользователя',
            $fields->eq(0)->text()
        );

        self::assertStringContainsString(
            'Некорректный адрес электронной почты',
            $fields->eq(1)->text()
        );

        self::assertStringContainsString(
            'Пароль должен содержать не менее 8 символов',
            $fields->eq(2)->text()
        );
    }

    public function testInvalidCsrfToken(): void
    {
        $client = $this->createAdminClient();

        $crawler = $client->request('GET', '/users/new');

        $form = $crawler->selectButton('Создать пользователя')->form([
            'user[name]' => 'Test User',
            'user[email]' => 'csrf-test@example.com',
            'user[plainPassword]' => 'TestPassword123',
            'user[_token]' => 'invalid-token',
        ]);

        $client->submit($form);

        self::assertResponseStatusCodeSame(200);

        self::assertSelectorTextContains(
            'form.isd-register-form',
            'CSRF'
        );
    }

    public function testSearchEscapesXss(): void
    {
        $client = $this->createAdminClient();

        $payload = '<script>alert("xss")</script>';

        $client->request(
            'GET',
            '/users?search=' . urlencode($payload)
        );

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $content);

        self::assertStringContainsString(
            '&lt;script&gt;',
            $content
        );
    }

    public function testInvalidSortDoesNotCauseSqlError(): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/users?sort=' . urlencode('name; DROP TABLE users')
        );

        self::assertResponseStatusCodeSame(200);
    }
}
