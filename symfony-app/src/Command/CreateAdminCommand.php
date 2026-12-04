<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Role;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Создание администратора системы'
)]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $io->title('Создание администратора');

        if (!$input->isInteractive()) {
            $io->error('Команда требует интерактивного ввода');

            return Command::FAILURE;
        }

        // Получаем роль администратора
        $role = $this->entityManager
            ->getRepository(Role::class)
            ->findOneBy(['name' => 'admin']);

        if ($role === null) {
            $io->error('Роль admin не найдена');

            return Command::FAILURE;
        }

        $name = trim((string) $io->ask('Имя администратора'));
        $email = strtolower(trim((string) $io->ask('Email')));

        // Проверяем корректность данных
        if ($name === '' || mb_strlen($name) > 150) {
            $io->error('Некорректное имя');

            return Command::FAILURE;
        }

        if (
            strlen($email) > 255 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $io->error('Некорректный email');

            return Command::FAILURE;
        }

        $existingUser = $this->entityManager
            ->getRepository(User::class)
            ->findOneBy(['email' => $email]);

        if ($existingUser !== null) {
            $io->error('Пользователь с таким email уже существует');

            return Command::FAILURE;
        }

        // Запрашиваем пароль со скрытым вводом
        $password = $this->askPassword($io, 'Пароль');
        $confirmation = $this->askPassword($io, 'Повтори пароль');

        if (
            mb_strlen($password) < 15 ||
            strlen($password) > 72 ||
            str_contains($password, "\0")
        ) {
            $io->error('Пароль должен содержать минимум 15 символов и максимум 72 байта');

            return Command::FAILURE;
        }

        if ($password !== $confirmation) {
            $io->error('Пароли не совпадают');

            return Command::FAILURE;
        }

        // Создаём администратора
        $user = new User();

        $user->setName($name);
        $user->setEmail($email);
        $user->setRole($role);
        $user->setIsActive(true);

        // Хешируем пароль средствами Symfony
        $user->setPasswordHash(
            $this->passwordHasher->hashPassword($user, $password)
        );

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success('Администратор успешно создан');

        return Command::SUCCESS;
    }

    private function askPassword(
        SymfonyStyle $io,
        string $message
    ): string {
        $question = new Question($message);

        $question->setHidden(true);
        $question->setHiddenFallback(false);

        return (string) $io->askQuestion($question);
    }
}
