<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Role;
use App\Entity\Category;
use App\Entity\Priority;
use App\Entity\Status;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:initialize-production',
    description: 'Инициализация справочников production-базы'
)]
final class InitializeProductionCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $io->title('Инициализация справочников');

        $created = 0;

        // 1. Роли пользователей
        $roles = [
            ['admin', 'Администратор системы'],
            ['manager', 'Менеджер IT-отдела'],
            ['technician', 'Специалист технической поддержки'],
            ['user', 'Обычный пользователь'],
        ];

        foreach ($roles as [$name, $description]) {
            $existing = $this->entityManager
                ->getRepository(Role::class)
                ->findOneBy(['name' => $name]);

            if ($existing === null) {
                $this->entityManager->persist(
                    new Role($name, $description)
                );

                $created++;
            }
        }

        // 2. Приоритеты заявок
        $priorities = [
            ['Низкий', 1],
            ['Средний', 2],
            ['Высокий', 3],
            ['Критический', 4],
        ];

        foreach ($priorities as [$name, $level]) {
            $repository = $this->entityManager
                ->getRepository(Priority::class);

            if ($repository->findOneBy(['name' => $name]) === null) {
                if ($repository->findOneBy(['level' => $level]) !== null) {
                    $io->error("Уровень приоритета $level уже занят");

                    return Command::FAILURE;
                }

                $this->entityManager->persist(
                    new Priority($name, $level)
                );

                $created++;
            }
        }

        // 3. Статусы заявок
        $statuses = [
            ['Новая', 1, false],
            ['В работе', 2, false],
            ['Решена', 3, true],
            ['Закрыта', 4, true],
        ];

        foreach ($statuses as [$name, $sortOrder, $isFinal]) {
            $repository = $this->entityManager
                ->getRepository(Status::class);

            if ($repository->findOneBy(['name' => $name]) === null) {
                if ($repository->findOneBy(['sortOrder' => $sortOrder]) !== null) {
                    $io->error("Порядок статуса $sortOrder уже занят");

                    return Command::FAILURE;
                }

                $this->entityManager->persist(
                    new Status($name, $sortOrder, $isFinal)
                );

                $created++;
            }
        }

        // 4. Категории заявок
        $categories = [
            'Компьютеры',
            'Ноутбуки',
            'Мониторы',
            'Принтеры',
            'Сканеры',
            'Клавиатуры',
            'Мыши',
            'Периферийные устройства',
            'Операционные системы',
            'Офисные программы',
            'Антивирусное ПО',
            'Установка программ',
            'Обновление программ',
            'Ошибки программ',
            'Локальная сеть',
            'Интернет',
            'Wi-Fi',
            'VPN',
            'Сетевое оборудование',
            'Серверы',
            'Базы данных',
            'Электронная почта',
            'Корпоративные аккаунты',
            'Восстановление пароля',
            'Права доступа',
            'Информационная безопасность',
            'Резервное копирование',
            'Восстановление данных',
            'Телефония',
            'Другое',
        ];

        foreach ($categories as $name) {
            $existing = $this->entityManager
                ->getRepository(Category::class)
                ->findOneBy(['name' => $name]);

            if ($existing === null) {
                $this->entityManager->persist(
                    new Category($name)
                );

                $created++;
            }
        }

        // Сохраняем новые записи в базе данных
        $this->entityManager->flush();

        $io->success("Инициализация завершена. Добавлено записей: $created");

        return Command::SUCCESS;
    }
}
