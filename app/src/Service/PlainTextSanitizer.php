<?php

namespace App\Service;

/**
 * Assainissement du texte libre saisi par les utilisateurs avant de le placer dans un e-mail :
 * pas de balises HTML, pas de caractères de contrôle (dont CR/LF dans les en-têtes), longueur bornée.
 * L'échappement HTML au rendu reste assuré par Twig ; ceci est une défense en profondeur.
 */
final class PlainTextSanitizer
{
    /** Texte sur une seule ligne (objet de mail, titre). */
    public static function line(string $text, int $maxLength): string
    {
        $text = strip_tags($text);
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s{2,}/u', ' ', $text));

        return self::truncate($text, $maxLength);
    }

    /** Texte multi-lignes (corps de message) : les sauts de ligne sont conservés, normalisés en \n. */
    public static function multiline(string $text, int $maxLength): string
    {
        $text = strip_tags(str_replace(["\r\n", "\r"], "\n", $text));
        $text = (string) preg_replace('/[^\P{Cc}\n\t]+|\p{Cf}+/u', '', $text);
        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));

        return self::truncate($text, $maxLength);
    }

    private static function truncate(string $text, int $maxLength): string
    {
        return mb_strlen($text) > $maxLength ? mb_substr($text, 0, $maxLength) : $text;
    }
}
