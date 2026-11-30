<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Ticket;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class TicketVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    public const CHANGE_STATUS = 'CHANGE_STATUS';
    public const DELETE = 'DELETE';
    public const ASSIGN = 'ASSIGN';
    public const COMMENT = 'COMMENT';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager
    ) {}

    protected function supports(
        string $attribute,
        mixed $subject
    ): bool {
        return $subject instanceof Ticket
            && in_array($attribute, [
                self::VIEW,
                self::EDIT,
                self::CHANGE_STATUS,
                self::DELETE,
                self::ASSIGN,
                self::COMMENT,
            ], true);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token
    ): bool {
        $user = $token->getUser();

        // Гостям и неактивным пользователям доступ запрещён
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }

        // Проверяем статус заявки
        $isClosed = $subject->getStatus()->getName() === 'Закрыта';

        // Удалять заявки может только администратор
        if ($attribute === self::DELETE) {
            return $this->accessDecisionManager->decide(
                $token,
                ['ROLE_ADMIN']
            );
        }

        // Назначение исполнителя
        if ($attribute === self::ASSIGN) {
            return !$isClosed
                && $this->accessDecisionManager->decide(
                    $token,
                    ['ROLE_MANAGER']
                );
        }

        // Запрещаем отправку сообщений в закрытых заявках
        if ($attribute === self::COMMENT && $isClosed) {
            return false;
        }

        // Менеджер и администратор могут выполнять
        // остальные действия с любой заявкой
        if ($this->accessDecisionManager->decide(
            $token,
            ['ROLE_MANAGER']
        )) {
            return true;
        }

        $userId = $user->getId();

        if ($userId === null) {
            return false;
        }

        // Проверяем автора заявки
        $isOwner = $subject->getCreatedBy()->getId() === $userId;

        // Проверяем назначенного исполнителя
        $assignedTo = $subject->getAssignedTo();

        $isAssigned = $assignedTo !== null
            && $assignedTo->getId() === $userId;

        // Специалист технической поддержки
        if ($this->accessDecisionManager->decide(
            $token,
            ['ROLE_TECHNICIAN']
        )) {
            return match ($attribute) {
                self::VIEW,
                self::COMMENT => $isOwner || $isAssigned,

                self::EDIT,
                self::CHANGE_STATUS => $isAssigned,

                default => false,
            };
        }

        // Обычный пользователь может просматривать
        // и комментировать только собственные заявки
        return match ($attribute) {
            self::VIEW,
            self::COMMENT => $isOwner,

            default => false,
        };
    }
}
