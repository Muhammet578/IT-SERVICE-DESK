<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Service;
use App\Form\DataTransformer\RubleAmountTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Название услуги',
                'empty_data' => '',
                'setter' => static function (
                    Service $service,
                    ?string $value
                ): void {
                    $service->setName($value ?? '');
                },
                'attr' => [
                    'maxlength' => 150,
                    'placeholder' => 'Настройка сервера',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'maxlength' => 5000,
                ],
            ]);

        // Оба денежных поля используют общий преобразователь
        foreach (
            [
                'price' => 'Цена продажи, ₽',
                'cost' => 'Себестоимость, ₽',
            ] as $field => $label
        ) {
            $builder->add($field, TextType::class, [
                'label' => $label,
                'attr' => [
                    'inputmode' => 'decimal',
                    'placeholder' => '1500.00',
                ],
                'invalid_message' =>
                'Введите неотрицательную сумму с точностью до двух знаков.',
            ]);

            $builder->get($field)
                ->addModelTransformer(
                    new RubleAmountTransformer()
                );
        }

        $builder->add('isActive', CheckboxType::class, [
            'label' => 'Активная услуга',
            'required' => false,
            'getter' => static fn(Service $service): bool
            => $service->isActive(),
            'setter' => static function (
                Service $service,
                bool $value
            ): void {
                $service->setIsActive($value);
            },
        ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Service::class,
            'csrf_protection' => true,
        ]);
    }
}
