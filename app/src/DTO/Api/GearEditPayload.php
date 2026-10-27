<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/gear/edit.
 */
class GearEditPayload
{
    #[Assert\NotBlank(message: 'Tous les champs sont obligatoires')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Équipement invalide.')]
    public int|string|null $possessionId = null;

    #[Assert\NotBlank(message: 'Le coût est obligatoire.', allowNull: false, normalizer: 'strval')]
    #[Assert\Regex(pattern: NumericValue::INTEGER_PATTERN, message: 'Coût invalide.')]
    public int|string|null $cost = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $note = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note orga ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $noteOrga = null;

    public function possessionIdOrNull(): ?int
    {
        return NumericValue::toInt($this->possessionId);
    }

    public function costValue(): int
    {
        return (int) NumericValue::toInt($this->cost);
    }
}
