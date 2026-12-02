<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\DTO\MediaUploadData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class MediaUploadDataTest extends KernelTestCase
{
    #[DataProvider('validImageProvider')]
    public function testValidImage(
        string $extension,
        string $mimeType
    ): void {
        self::bootKernel();

        $validator = self::getContainer()->get(
            ValidatorInterface::class
        );

        $path = tempnam(sys_get_temp_dir(), 'media_');

        self::assertNotFalse($path);

        try {
            // Создаём настоящее тестовое изображение
            $image = imagecreatetruecolor(800, 600);

            self::assertNotFalse($image);

            $result = match ($extension) {
                'jpg' => imagejpeg($image, $path),
                'png' => imagepng($image, $path),
                'webp' => imagewebp($image, $path),
            };

            self::assertTrue($result);

            $data = new MediaUploadData();

            $data->file = new UploadedFile(
                $path,
                'test.' . $extension,
                $mimeType,
                UPLOAD_ERR_OK,
                true
            );

            // Проверяем отсутствие ошибок валидации
            $violations = $validator->validate($data);

            self::assertCount(
                0,
                $violations,
                (string) $violations
            );
        } finally {
            // Удаляем временный тестовый файл
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public static function validImageProvider(): iterable
    {
        yield 'Valid JPEG' => ['jpg', 'image/jpeg'];
        yield 'Valid PNG' => ['png', 'image/png'];
        yield 'Valid WebP' => ['webp', 'image/webp'];
    }

    #[DataProvider('invalidFileProvider')]
    public function testInvalidFile(
        string $filename,
        string $content,
        string $expectedMessage
    ): void {
        self::bootKernel();

        $validator = self::getContainer()->get(
            ValidatorInterface::class
        );

        $path = tempnam(sys_get_temp_dir(), 'media_');

        self::assertNotFalse($path);

        try {
            self::assertNotFalse(
                file_put_contents($path, $content)
            );

            $data = new MediaUploadData();

            // Имитируем поддельный Content-Type от клиента
            $data->file = new UploadedFile(
                $path,
                $filename,
                'image/jpeg',
                UPLOAD_ERR_OK,
                true
            );

            $violations = $validator->validate($data);

            $messages = [];

            foreach ($violations as $violation) {
                $messages[] = $violation->getMessage();
            }

            // Проверяем конкретную причину отказа
            self::assertContains(
                $expectedMessage,
                $messages
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public static function invalidFileProvider(): iterable
    {
        $mimeError = 'Разрешены только JPEG, PNG и WebP';

        yield 'Text renamed to JPG' => [
            'photo.jpg',
            'This is not an image.',
            $mimeError,
        ];

        yield 'PHP renamed to JPG' => [
            'photo.jpg',
            '<?php echo "test"; ?>',
            $mimeError,
        ];

        yield 'Double extension PHP JPG' => [
            'shell.php.jpg',
            '<?php echo "test"; ?>',
            $mimeError,
        ];

        yield 'Double extension JPG PHP' => [
            'shell.jpg.php',
            '<?php echo "test"; ?>',
            $mimeError,
        ];

        yield 'HTML instead of JPEG' => [
            'photo.jpg',
            '<html><body>Test</body></html>',
            $mimeError,
        ];

        yield 'SVG with JavaScript' => [
            'photo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg">
            <script>alert("test")</script>
        </svg>',
            $mimeError,
        ];

        yield 'Unknown MIME type' => [
            'unknown.jpg',
            str_repeat("\0", 1024),
            $mimeError,
        ];

        yield 'Empty file' => [
            'empty.jpg',
            '',
            'Нельзя загрузить пустой файл',
        ];
    }

    #[DataProvider('imageLimitsProvider')]
    public function testImageLimits(
        int $width,
        int $height,
        bool $oversized,
        string $expectedMessage
    ): void {
        self::bootKernel();

        $validator = self::getContainer()->get(
            ValidatorInterface::class
        );

        $path = tempnam(sys_get_temp_dir(), 'media_');

        self::assertNotFalse($path);

        try {
            // Генерируем настоящее JPEG-изображение
            $image = imagecreatetruecolor($width, $height);

            self::assertNotFalse($image);
            self::assertTrue(imagejpeg($image, $path));

            if ($oversized) {
                // Искусственно увеличиваем размер файла
                self::assertNotFalse(file_put_contents(
                    $path,
                    str_repeat("\0", 6_000_000),
                    FILE_APPEND
                ));
            }

            clearstatcache(true, $path);

            $data = new MediaUploadData();

            $data->file = new UploadedFile(
                $path,
                'test.jpg',
                'image/jpeg',
                UPLOAD_ERR_OK,
                true
            );

            $violations = $validator->validate($data);

            $messages = [];

            foreach ($violations as $violation) {
                $messages[] = $violation->getMessage();
            }

            self::assertContains(
                $expectedMessage,
                $messages
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public static function imageLimitsProvider(): iterable
    {
        yield 'File larger than 5 MB' => [
            800,
            600,
            true,
            'Размер файла не должен превышать 5 МБ',
        ];

        yield 'Width exceeds 6000 pixels' => [
            6001,
            100,
            false,
            'Ширина изображения не должна превышать 6000 пикселей',
        ];

        yield 'Height exceeds 6000 pixels' => [
            100,
            6001,
            false,
            'Высота изображения не должна превышать 6000 пикселей',
        ];
    }

    public function testMissingFile(): void
    {
        self::bootKernel();

        $validator = self::getContainer()->get(
            ValidatorInterface::class
        );

        $data = new MediaUploadData();

        $violations = $validator->validate($data);

        self::assertCount(1, $violations);

        self::assertSame(
            'Выберите изображение для загрузки',
            $violations[0]->getMessage()
        );
    }
}
