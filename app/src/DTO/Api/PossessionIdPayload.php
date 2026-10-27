<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/gear/delete.
 */
class PossessionIdPayload
{
    #[Assert\NotBlank(message: 'Aucun équipement sélectionné.')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Équipement invalide.')]
    public int|string|null $possessionId = null;

    public function possessionIdOrNull(): ?int
    {
        return NumericValue::toInt($this->possessionId);
    }
}
