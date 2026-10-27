<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /account/profile/edit.
 */
class ProfilePayload
{
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 127, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 127, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $firstname = null;

    #[Assert\NotBlank(message: 'Le numéro de téléphone est obligatoire.')]
    #[Assert\Length(max: 30, maxMessage: 'Le numéro de téléphone est trop long.')]
    #[Assert\Regex(pattern: '/^[0-9+().\/\- ]{6,30}$/', message: 'Le numéro de téléphone est invalide.')]
    public ?string $phone = null;

    #[Assert\NotNull(message: 'Le droit à l\'image est obligatoire.')]
    public ?bool $droitImage = null;
}
