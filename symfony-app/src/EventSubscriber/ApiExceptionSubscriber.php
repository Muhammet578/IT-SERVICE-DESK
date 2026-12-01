<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly LoggerInterface $logger
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 2],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();

        // Обрабатываем только REST API, исключая Swagger
        if (!preg_match(
            '#^/api(?:$|/(?!doc(?:[./]|$)))#',
            $path
        )) {
            return;
        }

        $exception = $event->getThrowable();

        $status = Response::HTTP_INTERNAL_SERVER_ERROR;
        $detail = 'Внутренняя ошибка сервера';
        $errors = [];
        $headers = [];

        // Ошибки аутентификации и авторизации
        if ($exception instanceof AuthenticationException) {
            $status = Response::HTTP_UNAUTHORIZED;
            $detail = 'Необходимо авторизоваться';
        } elseif ($exception instanceof AccessDeniedException) {
            $status = $this->security->getUser() === null
                ? Response::HTTP_UNAUTHORIZED
                : Response::HTTP_FORBIDDEN;

            $detail = $status === Response::HTTP_UNAUTHORIZED
                ? 'Необходимо авторизоваться'
                : 'Недостаточно прав для выполнения операции';
        } elseif ($exception instanceof ExtraAttributesException) {
            $status = Response::HTTP_BAD_REQUEST;
            $detail = 'Запрос содержит недопустимые поля';
        } elseif ($exception instanceof HttpExceptionInterface) {
            // Сохраняем исходный HTTP-код и заголовки
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();

            $detail = match ($status) {
                400 => 'Некорректный запрос',
                401 => 'Необходимо авторизоваться',
                403 => 'Доступ запрещён',
                404 => 'Запрашиваемый ресурс не найден',
                405 => 'HTTP-метод не поддерживается',
                409, 422 => $exception->getMessage()
                    ?: 'Невозможно выполнить операцию',
                415 => 'Неподдерживаемый формат запроса',
                default => Response::$statusTexts[$status]
                    ?? 'Ошибка запроса',
            };
        }

        // Извлекаем ошибки валидации DTO
        $previous = $exception;

        while ($previous !== null) {
            if ($previous instanceof ValidationFailedException) {
                foreach ($previous->getViolations() as $violation) {
                    $errors[] = [
                        'field' => $violation->getPropertyPath(),
                        'message' => $violation->getMessage(),
                    ];
                }

                $detail = 'Ошибка валидации данных';

                break;
            }

            $previous = $previous->getPrevious();
        }

        // Технические ошибки записываем в лог, а не в JSON
        if ($status >= 500) {
            $this->logger->error('REST API error', [
                'exception' => $exception,
            ]);

            $detail = 'Внутренняя ошибка сервера';
            $errors = [];
        }

        // Формируем единый формат ответа
        $response = new JsonResponse([
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
            'errors' => $errors,
        ], $status, $headers);

        $response->headers->set(
            'Content-Type',
            'application/problem+json'
        );

        $response->headers->set('Cache-Control', 'no-store');

        $event->setResponse($response);
    }
}
