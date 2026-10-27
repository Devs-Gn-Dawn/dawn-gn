<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/contact (formulaire de contact, ouvert aux visiteurs non connectés).
 */
class PublicContactPayload
{
    public const MAX_SUBJECT = 150;
    public const MAX_MESSAGE = 5000;

    #[Assert\NotBlank(message: 'Le sujet est obligatoire.')]
    #[Assert\Length(max: self::MAX_SUBJECT, maxMessage: 'Le sujet ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $subject = null;

    #[Assert\NotBlank(message: 'Le message est obligatoire.')]
    #[Assert\Length(max: self::MAX_MESSAGE, maxMessage: 'Le message ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $message = null;

    /** Seulement pour un visiteur non connecté (sinon l'email du compte est utilisé). */
    #[Assert\Email(message: 'Email invalide', mode: Assert\Email::VALIDATION_MODE_HTML5)]
    #[Assert\Length(max: 254, maxMessage: 'L\'email ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    public int|string|bool|null $generic = null;

    public function isGeneric(): bool
    {
        return \in_array($this->generic, [1, '1', true], true);
    }
}
