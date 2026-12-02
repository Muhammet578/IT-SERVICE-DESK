<?php

declare(strict_types=1);

namespace App\Form;

use App\DTO\MediaUploadData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MediaUploadType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('file', FileType::class, [
                'label' => 'Прикрепить изображение',
                'required' => true,
                'help' => 'JPEG, PNG или WebP. Максимум 5 МБ.',

                // Ограничиваем выбор файлов в браузере
                'attr' => [
                    'accept' => 'image/jpeg,image/png,image/webp',
                    'class' => 'form-control',
                ],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => MediaUploadData::class,
            'csrf_protection' => true,
            'csrf_token_id' => 'media_upload',
        ]);
    }
}
