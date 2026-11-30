<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\CommentCreateData;
use App\Entity\Comment;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class CommentService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {}

    public function create(
        Ticket $ticket,
        User $author,
        CommentCreateData $data
    ): Comment {
        // Проверяем активность пользователя
        if (!$author->isActive()) {
            throw new \DomainException(
                'Неактивный пользователь не может отправлять сообщения.'
            );
        }

        // Запрещаем отправку сообщений в закрытой заявке
        if ($ticket->getStatus()->getName() === 'Закрыта') {
            throw new \DomainException(
                'Нельзя отправлять сообщения в закрытой заявке.'
            );
        }

        // Проверяем и очищаем текст сообщения
        $content = trim($data->content ?? '');

        if ($content === '') {
            throw new \InvalidArgumentException(
                'Сообщение не может быть пустым.'
            );
        }

        if (mb_strlen($content, 'UTF-8') > 3000) {
            throw new \InvalidArgumentException(
                'Сообщение не должно превышать 3000 символов.'
            );
        }

        // Создаём комментарий
        $comment = new Comment(
            $ticket,
            $author,
            $content
        );

        // Сохраняем комментарий в базе данных
        $this->entityManager->persist($comment);
        $this->entityManager->flush();

        return $comment;
    }
}
