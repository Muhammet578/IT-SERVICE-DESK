<?php

declare(strict_types=1);

namespace App\DTO;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class MediaUploadData
{
    #[Assert\NotNull(
        message: 'Выберите изображение для загрузки'
    )]

    // Проверяем содержимое, размер и разрешение изображения
    #[Assert\Image(
        maxSize: '5M',
        mimeTypes: [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        maxWidth: 6000,
        maxHeight: 6000,
        detectCorrupted: true,
        maxSizeMessage: 'Размер файла не должен превышать 5 МБ',
        mimeTypesMessage: 'Разрешены только JPEG, PNG и WebP',
        maxWidthMessage: 'Ширина изображения не должна превышать 6000 пикселей',
        maxHeightMessage: 'Высота изображения не должна превышать 6000 пикселей',
        corruptedMessage: 'Изображение повреждено',
        sizeNotDetectedMessage: 'Не удалось определить размеры изображения',
        disallowEmptyMessage: 'Нельзя загрузить пустой файл'
    )]
    public ?UploadedFile $file = null;
}
