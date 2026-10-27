<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/mode-checkin.
 */
class ModeCheckinPayload
{
    #[Assert\NotNull(message: 'Données manquantes')]
    public ?bool $modeCheckin = null;
}
