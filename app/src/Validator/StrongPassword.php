<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Politique de mot de passe unique pour l'application (inscription, changement, réinitialisation,
 * création par un admin) : 12 caractères minimum, pas dans une fuite connue (HaveIBeenPwned).
 *
 * L'appel réseau de NotCompromisedPassword est désactivé en test/CI (framework.validation.not_compromised_password: false)
 * et, en production, une indisponibilité du service ne bloque pas l'utilisateur (skipOnError).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
class StrongPassword extends Compound
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 128;

    /**
     * @param array<string, mixed> $options
     *
     * @return array<int, \Symfony\Component\Validator\Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Type('string', message: 'Le mot de passe est invalide.'),
            new Assert\Length(
                min: self::MIN_LENGTH,
                max: self::MAX_LENGTH,
                minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                maxMessage: 'Le mot de passe ne peut pas dépasser {{ limit }} caractères.',
            ),
            new Assert\NotCompromisedPassword(
                message: 'Ce mot de passe a déjà fuité publiquement : choisissez-en un autre.',
                skipOnError: true,
            ),
        ];
    }
}
