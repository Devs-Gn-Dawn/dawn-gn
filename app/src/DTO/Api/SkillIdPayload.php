<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/skill/delete.
 */
class SkillIdPayload
{
    #[Assert\NotBlank(message: 'Paramètre skillId manquant')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Compétence invalide.')]
    public int|string|null $skillId = null;

    public function skillIdOrNull(): ?int
    {
        return NumericValue::toInt($this->skillId);
    }
}
