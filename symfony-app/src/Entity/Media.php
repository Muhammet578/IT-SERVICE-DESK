<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MediaRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MediaRepository::class)]
#[ORM\Table(name: 'media')]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    // Уникальное физическое имя файла
    #[ORM\Column(length: 255, unique: true)]
    private string $storageKey;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 100)]
    private string $mimeType;

    // Размер файла в байтах
    #[ORM\Column]
    private int $size;

    // Контрольная сумма SHA-256
    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column]
    private int $width;

    #[ORM\Column]
    private int $height;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // Пользователь, загрузивший изображение
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $uploadedBy;

    // Заявка, к которой прикреплено изображение
    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Ticket $ticket;

    public function __construct(
        string $storageKey,
        string $originalName,
        string $mimeType,
        int $size,
        string $checksum,
        int $width,
        int $height,
        User $uploadedBy,
        Ticket $ticket
    ) {
        $this->storageKey = $storageKey;
        $this->originalName = $originalName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->checksum = $checksum;
        $this->width = $width;
        $this->height = $height;
        $this->uploadedBy = $uploadedBy;
        $this->ticket = $ticket;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUploadedBy(): User
    {
        return $this->uploadedBy;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }
}
