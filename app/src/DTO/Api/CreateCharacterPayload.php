<?php

namespace App\DTO\Api;

use App\Entity\ClassType;
use App\Entity\FactionType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/create_character (création par un orga pour un joueur).
 */
class CreateCharacterPayload
{
    #[Assert\NotBlank(message: 'Le nom du personnage est obligatoire')]
    #[Assert\Length(min: 2, max: 50, minMessage: 'Le nom doit faire au moins 2 caractères', maxMessage: 'Le nom ne peut pas dépasser 50 caractères')]
    public ?string $character_name = null;

    #[Assert\NotBlank(message: 'La faction est obligatoire')]
    #[Assert\Choice(callback: [self::class, 'factionValues'], message: 'Faction invalide')]
    public ?string $faction = null;

    #[Assert\NotBlank(message: 'La classe est obligatoire')]
    #[Assert\Choice(callback: [self::class, 'classValues'], message: 'Classe invalide')]
    public ?string $class = null;

    #[Assert\NotBlank(message: 'L\'ID de l\'utilisateur est obligatoire')]
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Identifiant utilisateur invalide.')]
    public int|string|null $userId = null;

    #[Assert\Length(max: 1000000, maxMessage: 'Le background ne peut pas dépasser 1 000 000 caractères')]
    public ?string $background = null;

    /** @return list<string> */
    public static function factionValues(): array
    {
        return array_map(static fn (FactionType $f): string => $f->value, FactionType::cases());
    }

    /** @return list<string> */
    public static function classValues(): array
    {
        return array_map(static fn (ClassType $c): string => $c->value, ClassType::cases());
    }

    public function userIdOrNull(): ?int
    {
        return NumericValue::toInt($this->userId);
    }
}
