<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/name/update.
 */
class CharacterNamePayload
{
    #[Assert\NotBlank(message: 'Le nom ne peut pas être vide', normalizer: 'trim')]
    #[Assert\Length(max: 127, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;
}
