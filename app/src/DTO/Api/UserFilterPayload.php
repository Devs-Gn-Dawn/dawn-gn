<?php

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/user/filter.
 */
class UserFilterPayload
{
    #[Assert\Choice(choices: UserPayload::ALLOWED_ROLES, message: 'Rôle inconnu.')]
    public ?string $role = null;
}
