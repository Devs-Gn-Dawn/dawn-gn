<?php

namespace App\DTO\Api;

/**
 * Les formulaires JS envoient souvent des identifiants ou des montants sous forme de chaîne
 * (valeur d'un <input>) : les DTO les acceptent en `int|string` et les convertissent ici,
 * après validation par une contrainte Regex.
 */
final class NumericValue
{
    public const INTEGER_PATTERN = '/^-?\d{1,9}$/';
    public const POSITIVE_INTEGER_PATTERN = '/^[1-9]\d{0,8}$/';

    public static function toInt(int|string|null $value): ?int
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (int) $value;
    }
}
