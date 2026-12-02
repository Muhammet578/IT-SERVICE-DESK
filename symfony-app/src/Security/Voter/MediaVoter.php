<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Media;
use App\Entity\Ticket;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MediaVoter extends Voter
{
    public const UPLOAD = 'MEDIA_UPLOAD';
    public const VIEW = 'MEDIA_VIEW';
    public const DELETE = 'MEDIA_DELETE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager
    ) {}

    protected function supports(
        string $attribute,
        mixed $subject
    ): bool {
        return match ($attribute) {
            self::UPLOAD => $subject instanceof Ticket,

            self::VIEW,
            self::DELETE => $subject instanceof Media,

            default => false,
        };
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token
    ): bool {
        $user = $token->getUser();

        // Запрещаем доступ гостям и неактивным пользователям
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }

        // Загрузка разрешена по правилам комментирования заявки
        if ($attribute === self::UPLOAD) {
            return $this->accessDecisionManager->decide(
                $token,
                [TicketVoter::COMMENT],
                $subject
            );
        }

        $ticket = $subject->getTicket();

        // Проверяем доступ к связанной заявке
        if (!$this->accessDecisionManager->decide(
            $token,
            [TicketVoter::VIEW],
            $ticket
        )) {
            return false;
        }

        if ($attribute === self::VIEW) {
            return true;
        }

        // Администратор может удалять любые вложения
        if ($this->accessDecisionManager->decide(
            $token,
            ['ROLE_ADMIN']
        )) {
            return true;
        }

        // Остальные пользователи удаляют только свои вложения
        return $user->getId() !== null
            && $subject->getUploadedBy()->getId() === $user->getId();
    }
}
