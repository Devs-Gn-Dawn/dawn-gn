<?php

namespace App\DTO\Api;

use App\Entity\FactionType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/user/{id}/update (et base de la création).
 */
class UserPayload
{
    public const ALLOWED_ROLES = ['ROLE_USER', 'ROLE_ORGA', 'ROLE_ADMIN'];

    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 127, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 127, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $firstname = null;

    #[Assert\NotBlank(message: 'L\'email est obligatoire.')]
    #[Assert\Email(message: 'L\'adresse email est invalide.', mode: Assert\Email::VALIDATION_MODE_HTML5)]
    #[Assert\Length(max: 127, maxMessage: 'L\'email ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    #[Assert\Length(max: 30, maxMessage: 'Le numéro de téléphone est trop long.')]
    #[Assert\Regex(pattern: '/^[0-9+().\/\- ]{6,30}$/', message: 'Le numéro de téléphone est invalide.')]
    public ?string $phone = null;

    /** @var list<string>|null */
    #[Assert\NotNull(message: 'Les rôles sont obligatoires.')]
    #[Assert\Count(min: 1, max: 3, minMessage: 'Au moins un rôle est obligatoire.')]
    #[Assert\All([new Assert\Choice(choices: self::ALLOWED_ROLES, message: 'Rôle inconnu.')])]
    public ?array $roles = null;

    #[Assert\When(
        expression: 'this.faction !== null and this.faction !== ""',
        constraints: [new Assert\Choice(callback: [self::class, 'factionValues'], message: 'Faction inconnue.')],
    )]
    public ?string $faction = null;

    /** @return list<string> */
    public static function factionValues(): array
    {
        return array_map(static fn (FactionType $f): string => $f->value, FactionType::cases());
    }

    /** @return list<string> */
    public function normalizedRoles(): array
    {
        $roles = array_values(array_unique(array_map('strval', $this->roles ?? [])));

        return $roles ?: ['ROLE_USER'];
    }

    public function factionOrNull(): ?FactionType
    {
        return null === $this->faction || '' === $this->faction ? null : FactionType::from($this->faction);
    }

    public function phoneOrEmpty(): string
    {
        return trim((string) $this->phone);
    }
}
