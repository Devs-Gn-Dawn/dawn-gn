<?php

namespace App\DTO\Api;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Corps JSON de POST /account/login/edit (email et/ou mot de passe).
 */
class LoginInfoPayload
{
    #[Assert\Email(message: 'L\'adresse email est invalide.', mode: Assert\Email::VALIDATION_MODE_HTML5)]
    #[Assert\Length(max: 127, maxMessage: 'L\'email ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    /** Vide = mot de passe inchangé. */
    #[Assert\When(expression: 'this.password !== null and this.password !== ""', constraints: [new StrongPassword()])]
    public ?string $password = null;

    public ?string $password_confirm = null;

    #[Assert\Callback]
    public function validatePasswordConfirmation(ExecutionContextInterface $context): void
    {
        if (null !== $this->password && '' !== $this->password && $this->password !== $this->password_confirm) {
            $context->buildViolation('Les mots de passe ne correspondent pas.')->atPath('password_confirm')->addViolation();
        }
    }
}
