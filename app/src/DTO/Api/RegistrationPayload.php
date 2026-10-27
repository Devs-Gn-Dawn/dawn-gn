<?php

namespace App\DTO\Api;

use App\Entity\EventType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de /account/registration/add et /account/registration/{id}/edit.
 */
class RegistrationPayload
{
    #[Assert\NotBlank(message: 'L\'événement est obligatoire.')]
    #[Assert\Choice(callback: [self::class, 'eventValues'], message: 'Événement invalide.')]
    public ?string $event = null;

    #[Assert\NotBlank(message: 'Le billet est obligatoire.')]
    #[Assert\Length(max: 127, maxMessage: 'Le numéro de billet ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $ticket = null;

    /** Joueur concerné (utilisable seulement par un orga ; ignoré pour un joueur). */
    #[Assert\Regex(pattern: NumericValue::POSITIVE_INTEGER_PATTERN, message: 'Identifiant utilisateur invalide.')]
    public int|string|null $userId = null;

    /** @return list<string> */
    public static function eventValues(): array
    {
        return array_values(EventType::getChoices());
    }

    public function userIdOrNull(): ?int
    {
        return NumericValue::toInt($this->userId);
    }
}
