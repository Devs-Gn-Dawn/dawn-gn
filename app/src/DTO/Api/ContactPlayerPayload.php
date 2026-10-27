<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/contact_player (mail d'un orga à un joueur).
 */
class ContactPlayerPayload
{
    #[Assert\NotBlank(message: 'Le destinataire est obligatoire.')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Destinataire invalide.')]
    public int|string|null $userId = null;

    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(max: ContactPlayerPayload::MAX_TITLE, maxMessage: 'Le titre ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $title = null;

    #[Assert\NotBlank(message: 'Le message est obligatoire.')]
    #[Assert\Length(max: ContactPlayerPayload::MAX_MESSAGE, maxMessage: 'Le message ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $message = null;

    public const MAX_TITLE = 150;
    public const MAX_MESSAGE = 5000;

    public function userIdOrNull(): ?int
    {
        return NumericValue::toInt($this->userId);
    }
}
