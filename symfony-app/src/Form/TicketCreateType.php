<?php

declare(strict_types=1);

namespace App\Form;

use App\DTO\TicketCreateData;
use App\Entity\Category;
use App\Entity\Priority;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TicketCreateType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder->add('title', TextType::class, [
            'label' => 'Название заявки',
            'attr' => [
                'placeholder' => 'Введите название заявки',
            ],
        ]);
        $builder->add('description', TextareaType::class, [
            'label' => 'Описание заявки',
            'attr' => [
                'placeholder' => 'Введите описание заявки',
                'rows' => 5,
            ],
        ]);
        $builder->add('category', EntityType::class, [
            'class' => Category::class,
            'choice_label' => 'name',
            'label' => 'Категория',
            'placeholder' => 'Выберите категорию',
        ]);
        $builder->add('priority', EntityType::class, [
            'class' => Priority::class,
            'choice_label' => 'name',
            'label' => 'Приорите',
            'placeholder' => 'Выберите приоритет',
        ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => TicketCreateData::class,
        ]);
    }
}
