<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON des routes d'ajout / retrait de points d'XP (compétences, équipement).
 */
class XpPayload
{
    #[Assert\NotBlank(message: 'Valeur d\'XP invalide')]
    #[Assert\Regex(pattern: '/^[1-9]\d{0,5}$/', message: 'Valeur d\'XP invalide')]
    public int|string|null $xp = null;

    public function xp(): int
    {
        return (int) $this->xp;
    }
}
