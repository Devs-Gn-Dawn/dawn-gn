<?php

namespace App\DTO\Api;

use App\Entity\AssetType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Corps JSON de POST /api/character/{id}/asset/add : soit un asset du catalogue (`assetId`),
 * soit un asset personnalisé (`isCustom` + `assetName`).
 */
class AssetAddPayload
{
    #[Assert\Choice(callback: [self::class, 'typeValues'], message: 'Type d\'asset invalide.')]
    public ?string $assetType = null;

    public ?bool $isCustom = null;

    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Quantité invalide.')]
    public int|string|null $assetQuantity = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetNote = null;

    #[Assert\Length(max: 5000, maxMessage: 'La note orga ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetNoteOrga = null;

    #[Assert\Length(max: 255, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetName = null;

    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Asset invalide.')]
    public int|string|null $assetId = null;

    #[Assert\Length(max: 5000, maxMessage: 'Le résumé ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetShort = null;

    #[Assert\Length(max: 20000, maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $assetDescription = null;

    /** @return list<string> */
    public static function typeValues(): array
    {
        return array_map(static fn (AssetType $t): string => $t->value, AssetType::cases());
    }

    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        if ($this->isCustom) {
            if (null === $this->assetName || '' === trim($this->assetName)) {
                $context->buildViolation('Tous les champs sont obligatoires')->atPath('assetName')->addViolation();
            }
        } elseif (null === NumericValue::toInt($this->assetId)) {
            $context->buildViolation('Tous les champs sont obligatoires')->atPath('assetId')->addViolation();
        }
    }

    /**
     * Tableau normalisé attendu par CharacterService::addAsset().
     *
     * @return array<string, mixed>
     */
    public function toServiceArray(): array
    {
        return [
            'assetId' => NumericValue::toInt($this->assetId),
            'isCustom' => (bool) $this->isCustom,
            'assetName' => $this->assetName,
            'assetType' => $this->assetType ?? AssetType::OBJECT->value,
            'assetQuantity' => max(1, NumericValue::toInt($this->assetQuantity) ?? 1),
            'assetNote' => $this->assetNote ?? '',
            'assetNoteOrga' => $this->assetNoteOrga ?? '',
            'assetShort' => $this->assetShort ?? '',
            'assetDescription' => $this->assetDescription ?? '',
        ];
    }
}
