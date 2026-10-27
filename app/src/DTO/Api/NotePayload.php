<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON des routes d'ajout / modification d'une note.
 */
class NotePayload
{
    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(max: 255, maxMessage: 'Le titre ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $title = null;

    #[Assert\NotBlank(message: 'Le contenu est obligatoire.')]
    #[Assert\Length(max: 10000, maxMessage: 'Le contenu ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $content = null;
}
