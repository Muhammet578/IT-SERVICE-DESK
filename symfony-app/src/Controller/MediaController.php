<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\MediaUploadData;
use App\Entity\User;
use App\Form\MediaUploadType;
use App\Repository\TicketRepository;
use App\Security\Voter\MediaVoter;
use App\Service\MediaStorage;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use App\Repository\MediaRepository;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MediaController extends AbstractController
{
    #[Route(
        '/tickets/{id}/media',
        name: 'app_media_upload',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['POST']
    )]
    public function upload(
        int $id,
        Request $request,
        TicketRepository $ticketRepository,
        MediaStorage $mediaStorage,
        LoggerInterface $logger
    ): Response {
        // Получаем заявку из базы данных
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Проверяем право загрузки изображения
        $this->denyAccessUnlessGranted(
            MediaVoter::UPLOAD,
            $ticket
        );

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $data = new MediaUploadData();

        $form = $this->createForm(
            MediaUploadType::class,
            $data
        );

        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            throw $this->createNotFoundException(
                'Форма загрузки не отправлена'
            );
        }

        // Возвращаем ошибки валидации пользователю
        if (!$form->isValid()) {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash(
                    'danger',
                    $error->getMessage()
                );
            }

            return $this->redirectToRoute(
                'find_tickets',
                ['id' => $id],
                Response::HTTP_SEE_OTHER
            );
        }

        try {
            // Передаём бизнес-логику сервису
            $mediaStorage->upload(
                $data,
                $ticket,
                $user
            );

            $this->addFlash(
                'success',
                'Изображение успешно загружено!'
            );
        } catch (ValidationFailedException $exception) {
            foreach ($exception->getViolations() as $violation) {
                $this->addFlash(
                    'danger',
                    $violation->getMessage()
                );
            }
        } catch (\Exception $exception) {
            // Внутренние ошибки записываем в журнал
            $logger->error(
                'Ошибка загрузки изображения',
                ['exception' => $exception]
            );

            $this->addFlash(
                'danger',
                'Не удалось загрузить изображение'
            );
        }

        return $this->redirectToRoute(
            'find_tickets',
            ['id' => $id],
            Response::HTTP_SEE_OTHER
        );
    }

    #[Route(
        '/media/{id}',
        name: 'app_media_show',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['GET']
    )]
    public function show(
        int $id,
        Request $request,
        MediaRepository $mediaRepository,
        MediaStorage $mediaStorage,
        LoggerInterface $logger
    ): Response {
        $media = $mediaRepository->find($id);

        if ($media === null) {
            throw $this->createNotFoundException(
                'Изображение не найдено'
            );
        }

        // Проверяем право просмотра изображения
        $this->denyAccessUnlessGranted(
            MediaVoter::VIEW,
            $media
        );

        $thumbnail = $request->query->getBoolean('thumbnail');

        try {
            $stream = $mediaStorage->readStream(
                $media,
                $thumbnail
            );
        } catch (FilesystemException $exception) {
            $logger->error(
                'Ошибка чтения изображения',
                ['exception' => $exception]
            );

            return new Response(
                'Изображение недоступно',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        }

        // Передаём изображение браузеру через поток
        return new StreamedResponse(
            function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type' => $media->getMimeType(),
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    #[Route(
        '/media/{id}',
        name: 'app_media_delete',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['DELETE']
    )]
    public function delete(
        int $id,
        Request $request,
        MediaRepository $mediaRepository,
        MediaStorage $mediaStorage,
        LoggerInterface $logger
    ): Response {
        $media = $mediaRepository->find($id);

        if ($media === null) {
            throw $this->createNotFoundException(
                'Изображение не найдено'
            );
        }

        // Проверяем право удаления
        $this->denyAccessUnlessGranted(
            MediaVoter::DELETE,
            $media
        );

        // Защищаем удаление от CSRF-атак
        if (!$this->isCsrfTokenValid(
            'media_delete_' . $id,
            $request->request->getString('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Недействительный CSRF-токен'
            );
        }

        $ticketId = $media->getTicket()->getId();

        try {
            $mediaStorage->delete($media);

            $this->addFlash(
                'success',
                'Изображение успешно удалено!'
            );
        } catch (\Exception $exception) {
            $logger->error(
                'Ошибка удаления изображения',
                ['exception' => $exception]
            );

            $this->addFlash(
                'danger',
                'Не удалось удалить изображение'
            );
        }

        return $this->redirectToRoute(
            'find_tickets',
            ['id' => $ticketId],
            Response::HTTP_SEE_OTHER
        );
    }
}
