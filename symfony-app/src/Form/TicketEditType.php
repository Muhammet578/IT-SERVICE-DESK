<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Entity\Ticket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Length;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;

final class TicketEditType extends AbstractType
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Название заявки',
                'attr' => [
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 255),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание проблемы',
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 5,
                ],
                'constraints' => [
                    new NotBlank(),
                ],
            ]);
        if ($options['can_assign']) {
            $builder->add('assignedTo', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'name',
                'label' => 'Исполнитель',
                'placeholder' => 'Оставить текущего исполнителя',
                'required' => false,
                'mapped' => false,
                'choices' => $this->userRepository->findActiveUsers([
                    'admin',
                    'manager',
                    'technician',
                ]),
                'attr' => [
                    'class' => 'form-select isd-register-input',
                ],
            ]);
        }
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Ticket::class,
            'csrf_protection' => true,
            'can_assign' => false,
        ]);

        $resolver->setAllowedTypes('can_assign', 'bool');
    }
}
