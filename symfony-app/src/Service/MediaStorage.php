<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\DTO\MediaUploadData;
use App\Entity\Media;
use App\Entity\Ticket;
use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class MediaStorage
{
    public function __construct(
        // Файловое хранилище Flysystem
        private readonly FilesystemOperator $mediaStorage,

        private readonly LoggerInterface $logger,

        // Работа с базой данных
        private readonly EntityManagerInterface $entityManager,

        // Серверная валидация загружаемых изображений
        private readonly ValidatorInterface $validator
    ) {}
    private function generateStorageKey(string $mimeType): string
    {
        // Определяем расширение по фактическому MIME-типу
        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new \InvalidArgumentException(
                'Неподдерживаемый тип изображения'
            ),
        };

        // Генерируем случайное имя и проверяем коллизии
        do {
            $storageKey = bin2hex(random_bytes(16)) . '.' . $extension;
        } while (
            $this->mediaStorage->fileExists('originals/' . $storageKey)
            || $this->mediaStorage->fileExists('thumbnails/' . $storageKey)
        );

        return $storageKey;
    }
    private function extractMetadata(UploadedFile $file): array
    {
        // Получаем путь к временному файлу
        $path = $file->getPathname();

        // Определяем реальные размеры изображения
        $dimensions = getimagesize($path);

        if ($dimensions === false) {
            throw new \RuntimeException(
                'Не удалось определить размеры изображения'
            );
        }

        // Вычисляем контрольную сумму файла
        $checksum = hash_file('sha256', $path);

        if ($checksum === false) {
            throw new \RuntimeException(
                'Не удалось вычислить контрольную сумму'
            );
        }

        $mimeType = $file->getMimeType();
        $size = $file->getSize();

        if ($mimeType === null || $size === false) {
            throw new \RuntimeException(
                'Не удалось получить метаданные файла'
            );
        }

        return [
            'originalName' => $file->getClientOriginalName(),
            'mimeType' => $mimeType,
            'size' => $size,
            'checksum' => $checksum,
            'width' => $dimensions[0],
            'height' => $dimensions[1],
        ];
    }
    private function storeOriginal(
        UploadedFile $file,
        string $storageKey
    ): void {
        // Открываем временный файл для чтения в бинарном режиме
        $stream = fopen($file->getPathname(), 'rb');

        if ($stream === false) {
            throw new \RuntimeException(
                'Не удалось открыть загруженный файл'
            );
        }

        try {
            // Сохраняем оригинал через Flysystem
            $this->mediaStorage->writeStream(
                'originals/' . $storageKey,
                $stream
            );
        } finally {
            // Закрываем поток даже при возникновении ошибки
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
    private function createThumbnail(
        UploadedFile $file,
        string $storageKey,
        array $metadata
    ): void {
        $path = $file->getPathname();

        // Загружаем изображение в зависимости от MIME-типа
        $source = match ($metadata['mimeType']) {
            'image/jpeg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default => throw new \RuntimeException(
                'Неподдерживаемый формат изображения'
            ),
        };

        if ($source === false) {
            throw new \RuntimeException(
                'Не удалось прочитать изображение'
            );
        }

        $width = $metadata['width'];
        $height = $metadata['height'];

        // Рассчитываем размеры с сохранением пропорций
        $scale = min(400 / $width, 400 / $height, 1);

        $newWidth = max(1, (int) floor($width * $scale));
        $newHeight = max(1, (int) floor($height * $scale));

        $thumbnail = imagecreatetruecolor(
            $newWidth,
            $newHeight
        );

        if ($thumbnail === false) {
            throw new \RuntimeException(
                'Не удалось создать миниатюру'
            );
        }

        // Сохраняем прозрачность PNG и WebP
        if (in_array($metadata['mimeType'], [
            'image/png',
            'image/webp',
        ], true)) {
            imagealphablending($thumbnail, false);
            imagesavealpha($thumbnail, true);

            $transparent = imagecolorallocatealpha(
                $thumbnail,
                0,
                0,
                0,
                127
            );

            imagefill($thumbnail, 0, 0, $transparent);
        }

        // Масштабируем изображение
        if (!imagecopyresampled(
            $thumbnail,
            $source,
            0,
            0,
            0,
            0,
            $newWidth,
            $newHeight,
            $width,
            $height
        )) {
            throw new \RuntimeException(
                'Не удалось масштабировать изображение'
            );
        }

        // Получаем бинарное содержимое миниатюры
        ob_start();

        try {
            $success = match ($metadata['mimeType']) {
                'image/jpeg' => imagejpeg($thumbnail, null, 85),
                'image/png' => imagepng($thumbnail, null, 6),
                'image/webp' => imagewebp($thumbnail, null, 85),
            };

            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (!$success || $content === false || $content === '') {
            throw new \RuntimeException(
                'Не удалось сформировать миниатюру'
            );
        }

        // Сохраняем миниатюру через Flysystem
        $this->mediaStorage->write(
            'thumbnails/' . $storageKey,
            $content
        );
    }
    public function upload(
        MediaUploadData $data,
        Ticket $ticket,
        User $uploadedBy
    ): Media {
        // Повторная серверная проверка входных данных
        $violations = $this->validator->validate($data);

        if (count($violations) > 0) {
            throw new ValidationFailedException($data, $violations);
        }

        $file = $data->file;

        if ($file === null) {
            throw new \InvalidArgumentException(
                'Изображение не выбрано'
            );
        }

        $metadata = $this->extractMetadata($file);

        $storageKey = $this->generateStorageKey(
            $metadata['mimeType']
        );

        try {
            // Сначала сохраняем физические файлы
            $this->storeOriginal($file, $storageKey);

            $this->createThumbnail(
                $file,
                $storageKey,
                $metadata
            );

            // Создаём запись с метаданными изображения
            $media = new Media(
                storageKey: $storageKey,
                originalName: mb_substr(
                    mb_scrub($metadata['originalName'], 'UTF-8'),
                    0,
                    255,
                    'UTF-8'
                ),
                mimeType: $metadata['mimeType'],
                size: $metadata['size'],
                checksum: $metadata['checksum'],
                width: $metadata['width'],
                height: $metadata['height'],
                uploadedBy: $uploadedBy,
                ticket: $ticket
            );

            $this->entityManager->persist($media);
            $this->entityManager->flush();

            return $media;
        } catch (\Throwable $exception) {
            // Удаляем файлы при неудачной загрузке
            $this->cleanupFiles($storageKey);

            throw $exception;
        }
    }
    private function cleanupFiles(string $storageKey): void
    {
        $paths = [
            'originals/' . $storageKey,
            'thumbnails/' . $storageKey,
        ];

        foreach ($paths as $path) {
            try {
                $this->mediaStorage->delete($path);
            } catch (\Throwable $exception) {
                // Ошибка очистки не должна скрывать исходную ошибку
                $this->logger->error(
                    'Не удалось удалить файл изображения',
                    [
                        'path' => $path,
                        'exception' => $exception,
                    ]
                );
            }
        }
    }
    public function readStream(
        Media $media,
        bool $thumbnail = false
    ) {
        // Определяем директорию хранения изображения
        $directory = $thumbnail
            ? 'thumbnails/'
            : 'originals/';

        return $this->mediaStorage->readStream(
            $directory . $media->getStorageKey()
        );
    }

    public function delete(Media $media): void
    {
        $storageKey = $media->getStorageKey();

        $paths = [
            'originals/' . $storageKey,
            'thumbnails/' . $storageKey,
        ];

        $backup = [];

        // Сохраняем содержимое файлов на случай ошибки
        foreach ($paths as $path) {
            if ($this->mediaStorage->fileExists($path)) {
                $backup[$path] = $this->mediaStorage->read($path);
            }
        }

        try {
            // Удаляем оригинал и миниатюру
            foreach ($paths as $path) {
                $this->mediaStorage->delete($path);
            }

            // Удаляем запись из базы данных
            $this->entityManager->remove($media);
            $this->entityManager->flush();
        } catch (\Throwable $exception) {

            // Восстанавливаем файлы при возникновении ошибки
            foreach ($backup as $path => $content) {
                try {
                    $this->mediaStorage->write($path, $content);
                } catch (\Throwable $restoreException) {
                    $this->logger->error(
                        'Не удалось восстановить изображение',
                        [
                            'path' => $path,
                            'exception' => $restoreException,
                        ]
                    );
                }
            }

            throw $exception;
        }
    }
}
