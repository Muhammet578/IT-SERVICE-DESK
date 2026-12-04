<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CustomerType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Имя клиента',
                'empty_data' => '',
                'setter' => static function (
                    Customer $customer,
                    ?string $value
                ): void {
                    $customer->setName($value ?? '');
                },
                'attr' => [
                    'maxlength' => 150,
                    'placeholder' => 'Иван Иванов',
                ],
            ])
            ->add('companyName', TextType::class, [
                'label' => 'Организация',
                'required' => false,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'ООО ТехноПлюс',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'required' => false,
                'attr' => ['maxlength' => 180],
            ])
            ->add('phone', TextType::class, [
                'label' => 'Телефон',
                'required' => false,
                'attr' => ['maxlength' => 30],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Активный клиент',
                'required' => false,
                'getter' => static fn(Customer $customer): bool
                => $customer->isActive(),
                'setter' => static function (
                    Customer $customer,
                    bool $value
                ): void {
                    $customer->setIsActive($value);
                },
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Customer::class,
            'csrf_protection' => true,
        ]);
    }
}
