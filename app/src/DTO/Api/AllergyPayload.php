<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON des routes d'ajout / modification d'une allergie.
 */
class AllergyPayload
{
    #[Assert\NotBlank(message: 'Le nom de l\'allergie est obligatoire.')]
    #[Assert\Length(max: 255, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;
}
