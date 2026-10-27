<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/gear/add (coût et notes : réservés aux orgas, ignorés sinon).
 */
class GearAddPayload
{
    #[Assert\NotBlank(message: 'Aucun équipement sélectionné.')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Équipement invalide.')]
    public int|string|null $gearId = null;

    #[Assert\Regex(pattern: NumericValue::INTEGER_PATTERN, message: 'Coût invalide.')]
    public int|string|null $gearCost = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $gearNote = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note orga ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $gearNoteOrga = null;

    public function gearIdOrNull(): ?int
    {
        return NumericValue::toInt($this->gearId);
    }

    public function costOrNull(): ?int
    {
        return NumericValue::toInt($this->gearCost);
    }
}
