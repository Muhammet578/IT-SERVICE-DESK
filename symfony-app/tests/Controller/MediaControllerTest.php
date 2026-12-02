<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\AuthenticatedWebTestCase;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaControllerTest extends AuthenticatedWebTestCase
{
    private const ADMIN_EMAIL = 'employee01@example.test';
    private const USER_EMAIL = 'employee11@example.test';

    private ?int $ticketId = null;
    private array $temporaryFiles = [];

    private function connection(): Connection
    {
        return self::getContainer()
            ->get('doctrine')
            ->getConnection();
    }

    private function storage(): FilesystemOperator
    {
        return self::getContainer()->get('media.storage');
    }

    private function createMediaClient(
        string $email = self::ADMIN_EMAIL
    ): KernelBrowser {
        $client = $this->createAuthenticatedClient(
            $email
        );

        // Сохраняем Memory Adapter между HTTP-запросами
        $client->disableReboot();
        $client->followRedirects(false);

        return $client;
    }

    private function loginAs(
        KernelBrowser $client,
        string $email
    ): void {
        $user = self::getContainer()
            ->get('doctrine')
            ->getRepository(User::class)
            ->findOneBy(['email' => $email]);

        self::assertInstanceOf(User::class, $user);

        $client->loginUser($user, 'main');
    }

    private function createTicket(
        string $ownerEmail = self::USER_EMAIL,
        string $status = 'Новая'
    ): int {
        $connection = $this->connection();

        // Используем справочники тестовой базы данных
        $ownerId = $connection->fetchOne(
            'SELECT id FROM users WHERE email = ?',
            [$ownerEmail]
        );

        $categoryId = $connection->fetchOne(
            'SELECT id FROM categories LIMIT 1'
        );

        $priorityId = $connection->fetchOne(
            'SELECT id FROM priorities LIMIT 1'
        );

        $statusId = $connection->fetchOne(
            'SELECT id FROM statuses WHERE name = ?',
            [$status]
        );

        self::assertNotFalse($ownerId);
        self::assertNotFalse($categoryId);
        self::assertNotFalse($priorityId);
        self::assertNotFalse($statusId);

        $now = date('Y-m-d H:i:s');

        $connection->insert('tickets', [
            'title' => 'Media test ' . bin2hex(random_bytes(6)),
            'description' => 'Test ticket for media upload',
            'created_by' => $ownerId,
            'assigned_to' => null,
            'category_id' => $categoryId,
            'priority_id' => $priorityId,
            'status_id' => $statusId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->ticketId = (int) $connection->lastInsertId();

        return $this->ticketId;
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'media_http_');

        self::assertNotFalse($path);

        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function createImage(
        string $format = 'jpg'
    ): UploadedFile {
        $path = $this->temporaryFile();

        $image = imagecreatetruecolor(800, 600);

        self::assertNotFalse($image);

        $result = match ($format) {
            'jpg' => imagejpeg($image, $path),
            'png' => imagepng($image, $path),
            'webp' => imagewebp($image, $path),
        };

        self::assertTrue($result);

        $mimeType = match ($format) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };

        return new UploadedFile(
            $path,
            'test.' . $format,
            $mimeType,
            UPLOAD_ERR_OK,
            true
        );
    }

    private function getUploadToken(
        KernelBrowser $client,
        int $ticketId
    ): string {
        $crawler = $client->request(
            'GET',
            '/tickets/' . $ticketId
        );

        self::assertResponseIsSuccessful();

        $token = $crawler
            ->filter('input[name="media_upload[_token]"]')
            ->attr('value');

        self::assertNotEmpty($token);

        return $token;
    }

    private function upload(
        KernelBrowser $client,
        int $ticketId,
        UploadedFile $file,
        string $token
    ): void {
        $client->request(
            'POST',
            '/tickets/' . $ticketId . '/media',
            [
                'media_upload' => [
                    '_token' => $token,
                ],
            ],
            [
                'media_upload' => [
                    'file' => $file,
                ],
            ]
        );
    }

    private function findMedia(int $ticketId): array|false
    {
        return $this->connection()->fetchAssociative(
            'SELECT * FROM media WHERE ticket_id = ?',
            [$ticketId]
        );
    }

    private function uploadValidMedia(
        KernelBrowser $client,
        int $ticketId,
        string $format = 'jpg'
    ): array {
        $token = $this->getUploadToken(
            $client,
            $ticketId
        );

        $this->upload(
            $client,
            $ticketId,
            $this->createImage($format),
            $token
        );

        self::assertResponseStatusCodeSame(303);

        $media = $this->findMedia($ticketId);

        self::assertIsArray($media);

        return $media;
    }

    private function getDeleteToken(
        KernelBrowser $client,
        int $ticketId,
        int $mediaId
    ): string {
        $crawler = $client->request(
            'GET',
            '/tickets/' . $ticketId
        );

        self::assertResponseIsSuccessful();

        $token = $crawler->filter(
            'form[data-media-delete][action="/media/'
                . $mediaId
                . '"] input[name="_token"]'
        )->attr('value');

        self::assertNotEmpty($token);

        return $token;
    }

    protected function tearDown(): void
    {
        try {
            // Удаляем только созданную тестом заявку
            if ($this->ticketId !== null) {
                $connection = $this->connection();

                $connection->delete('media', [
                    'ticket_id' => $this->ticketId,
                ]);

                $connection->delete('comments', [
                    'ticket_id' => $this->ticketId,
                ]);

                $connection->delete('tickets', [
                    'id' => $this->ticketId,
                ]);
            }
        } finally {
            foreach ($this->temporaryFiles as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            parent::tearDown();
        }
    }

    // Полный жизненный цикл через HTTP

    #[DataProvider('imageProvider')]
    public function testMediaLifecycle(
        string $format,
        string $mimeType
    ): void {
        $client = $this->createMediaClient(
            self::USER_EMAIL
        );

        $ticketId = $this->createTicket();

        $media = $this->uploadValidMedia(
            $client,
            $ticketId,
            $format
        );

        $id = (int) $media['id'];
        $key = $media['storage_key'];

        self::assertSame(
            $mimeType,
            $media['mime_type']
        );

        self::assertSame(
            800,
            (int) $media['width']
        );

        self::assertSame(
            600,
            (int) $media['height']
        );

        self::assertTrue(
            $this->storage()->fileExists(
                'originals/' . $key
            )
        );

        // Получаем оригинальное изображение
        $client->request('GET', '/media/' . $id);

        self::assertResponseStatusCodeSame(200);

        self::assertResponseHeaderSame(
            'Content-Type',
            $mimeType
        );

        self::assertResponseHeaderSame(
            'X-Content-Type-Options',
            'nosniff'
        );

        $content = $client
            ->getInternalResponse()
            ->getContent();

        self::assertSame(
            $media['checksum'],
            hash('sha256', $content)
        );

        // Получаем миниатюру
        $client->request(
            'GET',
            '/media/' . $id . '?thumbnail=1'
        );

        self::assertResponseStatusCodeSame(200);

        $dimensions = getimagesizefromstring(
            $client->getInternalResponse()->getContent()
        );

        self::assertNotFalse($dimensions);
        self::assertSame(400, $dimensions[0]);
        self::assertSame(300, $dimensions[1]);

        // Удаляем изображение с действительным CSRF
        $token = $this->getDeleteToken(
            $client,
            $ticketId,
            $id
        );

        $client->request(
            'POST',
            '/media/' . $id,
            [
                '_method' => 'DELETE',
                '_token' => $token,
            ]
        );

        self::assertResponseStatusCodeSame(303);

        self::assertFalse(
            $this->findMedia($ticketId)
        );

        self::assertFalse(
            $this->storage()->fileExists(
                'originals/' . $key
            )
        );

        self::assertFalse(
            $this->storage()->fileExists(
                'thumbnails/' . $key
            )
        );

        // После удаления изображение недоступно
        $client->request('GET', '/media/' . $id);

        self::assertResponseStatusCodeSame(404);
    }

    public static function imageProvider(): iterable
    {
        yield 'JPEG' => ['jpg', 'image/jpeg'];
        yield 'PNG' => ['png', 'image/png'];
        yield 'WebP' => ['webp', 'image/webp'];
    }

    // Загрузка недопустимых файлов

    #[DataProvider('invalidUploadProvider')]
    public function testInvalidUpload(
        string $filename,
        string $content
    ): void {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket();

        $token = $this->getUploadToken(
            $client,
            $ticketId
        );

        $path = $this->temporaryFile();

        file_put_contents($path, $content);

        $file = new UploadedFile(
            $path,
            $filename,
            'image/jpeg',
            UPLOAD_ERR_OK,
            true
        );

        $this->upload(
            $client,
            $ticketId,
            $file,
            $token
        );

        self::assertResponseStatusCodeSame(303);

        // Недопустимый файл не должен попасть в БД
        self::assertFalse(
            $this->findMedia($ticketId)
        );

        $files = $this->storage()
            ->listContents('', true)
            ->filter(
                static fn($item): bool => $item->isFile()
            )
            ->toArray();

        self::assertCount(0, $files);
    }

    public static function invalidUploadProvider(): iterable
    {
        yield 'Fake JPEG' => [
            'photo.jpg',
            'This is not an image.',
        ];

        yield 'PHP disguised as JPEG' => [
            'shell.php.jpg',
            '<?php echo "test"; ?>',
        ];

        yield 'Empty image' => [
            'empty.jpg',
            '',
        ];
    }

    // Запрещаем загрузку без действительного CSRF

    public function testInvalidUploadCsrf(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket();

        $this->upload(
            $client,
            $ticketId,
            $this->createImage(),
            'invalid-token'
        );

        self::assertResponseStatusCodeSame(303);

        self::assertFalse(
            $this->findMedia($ticketId)
        );
    }

    // Запрещаем удаление без действительного CSRF

    public function testInvalidDeleteCsrf(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket();

        $media = $this->uploadValidMedia(
            $client,
            $ticketId
        );

        $client->request(
            'DELETE',
            '/media/' . $media['id'],
            ['_token' => 'invalid-token']
        );

        self::assertResponseStatusCodeSame(403);

        self::assertIsArray(
            $this->findMedia($ticketId)
        );

        self::assertTrue(
            $this->storage()->fileExists(
                'originals/' . $media['storage_key']
            )
        );

        self::assertTrue(
            $this->storage()->fileExists(
                'thumbnails/' . $media['storage_key']
            )
        );
    }

    // Несуществующие изображения и заявки

    public function testNotFound(): void
    {
        $client = $this->createMediaClient();

        $client->request('GET', '/media/999999999');

        self::assertResponseStatusCodeSame(404);

        $client->request('DELETE', '/media/999999999');

        self::assertResponseStatusCodeSame(404);

        $client->request(
            'POST',
            '/tickets/999999999/media'
        );

        self::assertResponseStatusCodeSame(404);
    }

    // Гость должен быть перенаправлен на авторизацию

    public function testUnauthorizedAccess(): void
    {
        $client = static::createClient();

        $client->followRedirects(false);

        $client->request('GET', '/media/1');

        self::assertResponseRedirects('/login');

        $client->request('DELETE', '/media/1');

        self::assertResponseRedirects('/login');

        $client->request('POST', '/tickets/1/media');

        self::assertResponseRedirects('/login');
    }

    // Обычный пользователь не имеет доступа к чужой заявке

    public function testForeignTicketAccessDenied(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket(
            self::ADMIN_EMAIL
        );

        $media = $this->uploadValidMedia(
            $client,
            $ticketId
        );

        $this->loginAs(
            $client,
            self::USER_EMAIL
        );

        $client->request(
            'GET',
            '/media/' . $media['id']
        );

        self::assertResponseStatusCodeSame(403);

        $client->request(
            'GET',
            '/media/' . $media['id'] . '?thumbnail=1'
        );

        self::assertResponseStatusCodeSame(403);

        $client->request(
            'POST',
            '/tickets/' . $ticketId . '/media'
        );

        self::assertResponseStatusCodeSame(403);

        $client->request(
            'DELETE',
            '/media/' . $media['id']
        );

        self::assertResponseStatusCodeSame(403);
    }

    // Пользователь не может удалить чужое вложение
    // даже в собственной заявке

    public function testCannotDeleteForeignMedia(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket(
            self::USER_EMAIL
        );

        // Изображение загружает администратор
        $media = $this->uploadValidMedia(
            $client,
            $ticketId
        );

        $id = (int) $media['id'];

        $token = $this->getDeleteToken(
            $client,
            $ticketId,
            $id
        );

        $this->loginAs(
            $client,
            self::USER_EMAIL
        );

        // Автор заявки может просматривать вложение
        $client->request('GET', '/media/' . $id);

        self::assertResponseStatusCodeSame(200);

        // Но кнопка удаления ему недоступна
        $crawler = $client->request(
            'GET',
            '/tickets/' . $ticketId
        );

        self::assertResponseIsSuccessful();

        self::assertCount(
            0,
            $crawler->filter('form[data-media-delete]')
        );

        $client->request(
            'DELETE',
            '/media/' . $id,
            ['_token' => $token]
        );

        self::assertResponseStatusCodeSame(403);

        self::assertIsArray(
            $this->findMedia($ticketId)
        );

        self::assertTrue(
            $this->storage()->fileExists(
                'originals/' . $media['storage_key']
            )
        );
    }

    // Администратор может удалить чужое вложение

    public function testAdminCanDeleteForeignMedia(): void
    {
        $client = $this->createMediaClient(
            self::USER_EMAIL
        );

        $ticketId = $this->createTicket();

        $media = $this->uploadValidMedia(
            $client,
            $ticketId
        );

        $this->loginAs(
            $client,
            self::ADMIN_EMAIL
        );

        $id = (int) $media['id'];

        $token = $this->getDeleteToken(
            $client,
            $ticketId,
            $id
        );

        $client->request(
            'DELETE',
            '/media/' . $id,
            ['_token' => $token]
        );

        self::assertResponseStatusCodeSame(303);

        self::assertFalse(
            $this->findMedia($ticketId)
        );
    }

    // Запрещаем загрузку в закрытую заявку

    public function testClosedTicketUploadDenied(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket(
            self::USER_EMAIL,
            'Закрыта'
        );

        $client->request(
            'POST',
            '/tickets/' . $ticketId . '/media'
        );

        self::assertResponseStatusCodeSame(403);

        self::assertFalse(
            $this->findMedia($ticketId)
        );
    }

    // Ошибка чтения из хранилища

    public function testStorageUnavailable(): void
    {
        $client = $this->createMediaClient();

        $ticketId = $this->createTicket();

        $media = $this->uploadValidMedia(
            $client,
            $ticketId
        );

        // Имитируем потерю физического файла
        $this->storage()->delete(
            'originals/' . $media['storage_key']
        );

        $client->request(
            'GET',
            '/media/' . $media['id']
        );

        self::assertResponseStatusCodeSame(503);

        self::assertStringContainsString(
            'Изображение недоступно',
            $client->getResponse()->getContent()
        );
    }
}
