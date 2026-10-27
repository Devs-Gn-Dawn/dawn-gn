<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/skill/add (coût et notes : réservés aux orgas, ignorés sinon).
 */
class SkillAddPayload
{
    #[Assert\NotBlank(message: 'Aucune compétence sélectionnée.')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Compétence invalide.')]
    public int|string|null $skillId = null;

    #[Assert\Regex(pattern: NumericValue::INTEGER_PATTERN, message: 'Coût invalide.')]
    public int|string|null $skillCost = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $skillNote = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note orga ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $skillNoteOrga = null;

    public function skillIdOrNull(): ?int
    {
        return NumericValue::toInt($this->skillId);
    }

    public function costOrNull(): ?int
    {
        return NumericValue::toInt($this->skillCost);
    }
}
