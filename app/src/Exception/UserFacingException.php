<?php

namespace App\Exception;

/**
 * Exception métier dont le message est écrit pour être affiché à l'utilisateur
 * (ex. « Points d'XP insuffisants »). Seules ces exceptions peuvent voir leur message
 * renvoyé dans une réponse JSON ; toute autre exception donne un message générique
 * (le détail reste dans les logs serveur).
 */
class UserFacingException extends \RuntimeException
{
}
