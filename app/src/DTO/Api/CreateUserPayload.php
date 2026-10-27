<?php

namespace App\DTO\Api;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps JSON de POST /api/user/create.
 */
class CreateUserPayload extends UserPayload
{
    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
    #[StrongPassword]
    public ?string $password = null;
}
