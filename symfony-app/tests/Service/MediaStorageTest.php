<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\DTO\MediaUploadData;
use App\Entity\Media;
use App\Entity\Ticket;
use App\Entity\User;
use App\Service\MediaStorage;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UnableToReadFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class MediaStorageTest extends KernelTestCase
{
    private Filesystem $filesystem;
    private EntityManagerInterface $entityManager;
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->filesystem = new Filesystem(
            new InMemoryFilesystemAdapter()
        );

        $this->entityManager = $this->createMock(
            EntityManagerInterface::class
        );
    }

    protected function tearDown(): void
    {
        // Удаляем временные файлы после каждого теста
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function createService(
        ?FilesystemOperator $storage = null
    ): MediaStorage {
        return new MediaStorage(
            mediaStorage: $storage ?? $this->filesystem,
            logger: new NullLogger(),
            entityManager: $this->entityManager,
            validator: self::getContainer()->get(
                ValidatorInterface::class
            )
        );
    }

    private function createTemporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'media_');

        self::assertNotFalse($path);

        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function createImageData(
        string $filename = 'test.jpg',
        string $format = 'jpg',
        int $width = 800,
        int $height = 600,
        ?string $clientMime = null
    ): MediaUploadData {
        $path = $this->createTemporaryFile();

        $image = imagecreatetruecolor($width, $height);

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

        $data = new MediaUploadData();

        $data->file = new UploadedFile(
            $path,
            $filename,
            $clientMime ?? $mimeType,
            UPLOAD_ERR_OK,
            true
        );

        return $data;
    }

    private function assertStorageEmpty(): void
    {
        // Проверяем отсутствие оставшихся файлов
        $files = $this->filesystem
            ->listContents('', true)
            ->filter(
                static fn($item): bool => $item->isFile()
            )
            ->toArray();

        self::assertCount(0, $files);
    }

    // Полный жизненный цикл изображения

    #[DataProvider('imageProvider')]
    public function testMediaLifecycle(
        string $format,
        string $mimeType,
        int $width,
        int $height,
        int $thumbnailWidth,
        int $thumbnailHeight
    ): void {
        $this->entityManager
            ->expects(self::once())
            ->method('persist')
            ->with(self::isInstanceOf(Media::class));

        $this->entityManager
            ->expects(self::once())
            ->method('remove');

        $this->entityManager
            ->expects(self::exactly(2))
            ->method('flush');

        $service = $this->createService();

        $data = $this->createImageData(
            'test.' . $format,
            $format,
            $width,
            $height
        );

        $path = $data->file->getPathname();

        $media = $service->upload(
            $data,
            new Ticket(),
            new User()
        );

        $key = $media->getStorageKey();

        // Проверяем метаданные
        self::assertSame(
            'test.' . $format,
            $media->getOriginalName()
        );

        self::assertSame($mimeType, $media->getMimeType());
        self::assertSame($width, $media->getWidth());
        self::assertSame($height, $media->getHeight());

        self::assertSame(
            filesize($path),
            $media->getSize()
        );

        self::assertSame(
            hash_file('sha256', $path),
            $media->getChecksum()
        );

        self::assertMatchesRegularExpression(
            '/^[a-f0-9]{32}\.' . $format . '$/',
            $key
        );

        self::assertTrue(
            $this->filesystem->fileExists(
                'originals/' . $key
            )
        );

        self::assertTrue(
            $this->filesystem->fileExists(
                'thumbnails/' . $key
            )
        );

        // Читаем оригинал
        $stream = $service->readStream($media);

        try {
            self::assertSame(
                file_get_contents($path),
                stream_get_contents($stream)
            );
        } finally {
            fclose($stream);
        }

        // Проверяем размеры и формат миниатюры
        $stream = $service->readStream($media, true);

        try {
            $thumbnail = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        $dimensions = getimagesizefromstring($thumbnail);

        self::assertNotFalse($dimensions);

        self::assertSame(
            $thumbnailWidth,
            $dimensions[0]
        );

        self::assertSame(
            $thumbnailHeight,
            $dimensions[1]
        );

        self::assertSame(
            $mimeType,
            $dimensions['mime']
        );

        $service->delete($media);

        $this->assertStorageEmpty();
    }

    public static function imageProvider(): iterable
    {
        yield 'JPEG landscape' => [
            'jpg',
            'image/jpeg',
            800,
            600,
            400,
            300,
        ];

        yield 'PNG portrait' => [
            'png',
            'image/png',
            600,
            800,
            300,
            400,
        ];

        yield 'WebP' => [
            'webp',
            'image/webp',
            800,
            600,
            400,
            300,
        ];

        yield 'Small image without enlargement' => [
            'jpg',
            'image/jpeg',
            100,
            80,
            100,
            80,
        ];
    }

    // Проверяем уникальные имена и безопасные пути

    public function testUniqueAndSafeStorageKeys(): void
    {
        $this->entityManager
            ->expects(self::exactly(4))
            ->method('persist');

        $this->entityManager
            ->expects(self::exactly(4))
            ->method('flush');

        $service = $this->createService();

        $filenames = [
            'screen.jpg',
            'screen.jpg',
            '../screen.jpg',
            '../../screen.jpg',
        ];

        $keys = [];

        foreach ($filenames as $filename) {
            $media = $service->upload(
                $this->createImageData($filename),
                new Ticket(),
                new User()
            );

            $key = $media->getStorageKey();

            self::assertMatchesRegularExpression(
                '/^[a-f0-9]{32}\.jpg$/',
                $key
            );

            self::assertNotContains($key, $keys);

            $keys[] = $key;
        }

        self::assertCount(4, array_unique($keys));

        foreach ($keys as $key) {
            self::assertTrue(
                $this->filesystem->fileExists(
                    'originals/' . $key
                )
            );

            self::assertTrue(
                $this->filesystem->fileExists(
                    'thumbnails/' . $key
                )
            );
        }

        $files = $this->filesystem
            ->listContents('', true)
            ->filter(
                static fn($item): bool => $item->isFile()
            )
            ->toArray();

        self::assertCount(8, $files);
    }

    // Проверяем определение настоящего MIME

    public function testClientMimeIsNotTrusted(): void
    {
        $this->entityManager
            ->expects(self::once())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $service = $this->createService();

        $data = $this->createImageData(
            filename: 'test.jpg',
            clientMime: 'image/png'
        );

        $media = $service->upload(
            $data,
            new Ticket(),
            new User()
        );

        self::assertSame(
            'image/jpeg',
            $media->getMimeType()
        );

        self::assertStringEndsWith(
            '.jpg',
            $media->getStorageKey()
        );
    }

    // Запрещаем загрузку PHP через сервис

    public function testInvalidFileIsRejected(): void
    {
        $path = $this->createTemporaryFile();

        file_put_contents(
            $path,
            '<?php echo "test"; ?>'
        );

        $data = new MediaUploadData();

        $data->file = new UploadedFile(
            $path,
            '../../x.php',
            'image/jpeg',
            UPLOAD_ERR_OK,
            true
        );

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->expectException(
            ValidationFailedException::class
        );

        try {
            $this->createService()->upload(
                $data,
                new Ticket(),
                new User()
            );
        } finally {
            $this->assertStorageEmpty();
        }
    }

    // Ошибка базы данных при загрузке

    public function testUploadDatabaseFailure(): void
    {
        $this->entityManager
            ->expects(self::once())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush')
            ->willThrowException(
                new \RuntimeException('Database failure')
            );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Database failure');

        try {
            $this->createService()->upload(
                $this->createImageData(),
                new Ticket(),
                new User()
            );
        } finally {
            // Оба файла должны быть удалены при сбое БД
            $this->assertStorageEmpty();
        }
    }

    // Ошибка Flysystem при записи файлов

    #[DataProvider('storageFailureProvider')]
    public function testStorageWriteFailure(
        string $failureStage
    ): void {
        $storage = $this->createMock(
            FilesystemOperator::class
        );

        $storage->method('fileExists')
            ->willReturnCallback(
                fn(string $path): bool =>
                $this->filesystem->fileExists($path)
            );

        $storage->expects(self::once())
            ->method('writeStream')
            ->willReturnCallback(
                function (
                    string $path,
                    $stream
                ) use ($failureStage): void {
                    $this->filesystem->writeStream(
                        $path,
                        $stream
                    );

                    // Имитируем ошибку после частичной записи
                    if ($failureStage === 'original') {
                        throw UnableToWriteFile::atLocation(
                            $path,
                            'Storage failure'
                        );
                    }
                }
            );

        $storage
            ->expects(
                $failureStage === 'thumbnail'
                    ? self::once()
                    : self::never()
            )
            ->method('write')
            ->willReturnCallback(
                function (
                    string $path,
                    string $content
                ): void {
                    $this->filesystem->write(
                        $path,
                        $content
                    );

                    throw UnableToWriteFile::atLocation(
                        $path,
                        'Storage failure'
                    );
                }
            );

        $storage->method('delete')
            ->willReturnCallback(
                function (string $path): void {
                    $this->filesystem->delete($path);
                }
            );

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->entityManager
            ->expects(self::never())
            ->method('flush');

        $this->expectException(
            UnableToWriteFile::class
        );

        try {
            $this->createService($storage)->upload(
                $this->createImageData(),
                new Ticket(),
                new User()
            );
        } finally {
            $this->assertStorageEmpty();
        }
    }

    public static function storageFailureProvider(): iterable
    {
        yield 'Original write failure' => ['original'];
        yield 'Thumbnail write failure' => ['thumbnail'];
    }

    // Восстановление файлов при ошибке удаления из БД

    public function testDeleteDatabaseFailure(): void
    {
        $this->entityManager
            ->expects(self::exactly(2))
            ->method('flush')
            ->willReturnCallback(
                function (): void {
                    static $calls = 0;

                    $calls++;

                    if ($calls === 2) {
                        throw new \RuntimeException(
                            'Delete database failure'
                        );
                    }
                }
            );

        $service = $this->createService();

        $media = $service->upload(
            $this->createImageData(),
            new Ticket(),
            new User()
        );

        $key = $media->getStorageKey();

        $original = $this->filesystem->read(
            'originals/' . $key
        );

        $thumbnail = $this->filesystem->read(
            'thumbnails/' . $key
        );

        $this->expectException(\RuntimeException::class);

        $this->expectExceptionMessage(
            'Delete database failure'
        );

        try {
            $service->delete($media);
        } finally {
            // Проверяем восстановление исходного содержимого
            self::assertSame(
                $original,
                $this->filesystem->read(
                    'originals/' . $key
                )
            );

            self::assertSame(
                $thumbnail,
                $this->filesystem->read(
                    'thumbnails/' . $key
                )
            );
        }
    }

    // Чтение отсутствующего физического файла

    public function testMissingPhysicalFile(): void
    {
        $this->entityManager
            ->expects(self::once())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush');
            
        $service = $this->createService();

        $media = $service->upload(
            $this->createImageData(),
            new Ticket(),
            new User()
        );

        $this->filesystem->delete(
            'originals/' . $media->getStorageKey()
        );

        $this->expectException(
            UnableToReadFile::class
        );

        $service->readStream($media);
    }
}
