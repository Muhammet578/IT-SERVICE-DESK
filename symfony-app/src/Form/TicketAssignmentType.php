<?php

declare(strict_types=1);

namespace App\Form;

use App\DTO\TicketAssignmentData;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TicketAssignmentType extends AbstractType
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {

        $builder->add('assignedTo', EntityType::class, [
            'class' => User::class,
            'choice_label' => 'name',
            'label' => 'Исполнитель',
            'placeholder' => 'Выберите исполнителя',
            'choices' => $this->userRepository->findActiveUsers([
                'admin',
                'manager',
                'technician',
            ]),
        ]);

    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => TicketAssignmentData::class,
        ]);
    }
}
