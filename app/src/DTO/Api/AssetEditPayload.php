<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/character/{id}/asset/edit.
 */
class AssetEditPayload
{
    #[Assert\NotBlank(message: 'Tous les champs sont obligatoires')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Asset invalide.')]
    public int|string|null $characterAssetId = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $note = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note orga ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $noteOrga = null;

    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Quantité invalide.')]
    public int|string|null $assetQuantity = null;

    #[Assert\Length(max: 255, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetName = null;

    #[Assert\Length(max: 20000, maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetDescription = null;

    #[Assert\Length(max: 5000, maxMessage: 'Le résumé ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetShort = null;

    public function characterAssetIdOrNull(): ?int
    {
        return NumericValue::toInt($this->characterAssetId);
    }

    /**
     * @return array<string, mixed>
     */
    public function toServiceArray(): array
    {
        return [
            'characterAssetId' => $this->characterAssetIdOrNull(),
            'note' => $this->note ?? '',
            'noteOrga' => $this->noteOrga ?? '',
            'assetQuantity' => max(1, NumericValue::toInt($this->assetQuantity) ?? 1),
            'assetName' => $this->assetName ?? '',
            'assetDescription' => $this->assetDescription ?? '',
            'assetShort' => $this->assetShort ?? '',
        ];
    }
}
