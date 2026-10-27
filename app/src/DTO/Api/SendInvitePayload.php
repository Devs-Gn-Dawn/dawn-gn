<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/send-invite : `test` vaut 1/true pour n'envoyer qu'un mail de test à l'admin.
 */
class SendInvitePayload
{
    #[Assert\NotNull(message: 'Le paramètre « test » est obligatoire (0 ou 1).')]
    #[Assert\Choice(choices: [0, 1, '0', '1', true, false], message: 'Valeur de « test » invalide.')]
    public int|string|bool|null $test = null;

    public function isTest(): bool
    {
        return \in_array($this->test, [1, '1', true], true);
    }
}
