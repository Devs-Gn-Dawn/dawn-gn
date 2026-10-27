<?php

namespace App\Service;

use App\DTO\Api\CreateUserPayload;
use App\DTO\Api\LoginInfoPayload;
use App\DTO\Api\ProfilePayload;
use App\DTO\Api\UserPayload;
use App\Exception\UserFacingException;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * Met à jour le profil d'un utilisateur
     */
    public function updateProfile(User $user, ProfilePayload $data): void
    {
        $user->setName(trim((string) $data->name));
        $user->setFirstname(trim((string) $data->firstname));
        $user->setPhone(trim((string) $data->phone));
        $user->setDroitImage((bool) $data->droitImage);

        $this->entityManager->flush();
    }

    /**
     * Met à jour les informations de connexion d'un utilisateur (email et/ou mot de passe).
     * La validité du mot de passe (politique, confirmation) est vérifiée en amont par LoginInfoPayload.
     */
    public function updateLoginInfo(User $user, LoginInfoPayload $data, UserPasswordHasherInterface $passwordHasher): void
    {
        if (null !== $data->email && '' !== $data->email && $data->email !== $user->getEmail()) {
            $this->assertEmailAvailable($data->email, $user);
            $user->setEmail($data->email);
        }

        if (null !== $data->password && '' !== $data->password) {
            $user->setPassword($passwordHasher->hashPassword($user, $data->password));
        }

        $this->entityManager->flush();
    }

    /**
     * Crée un nouvel utilisateur
     */
    public function createUser(CreateUserPayload $data, UserPasswordHasherInterface $passwordHasher): User
    {
        $this->assertEmailAvailable((string) $data->email);

        $user = new User();
        $this->hydrate($user, $data);
        $user->setSocial('');
        $user->setPassword($passwordHasher->hashPassword($user, (string) $data->password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * Met à jour un utilisateur
     */
    public function updateUser(User $user, UserPayload $data): void
    {
        $this->assertEmailAvailable((string) $data->email, $user);
        $this->hydrate($user, $data);

        $this->entityManager->flush();
    }

    private function hydrate(User $user, UserPayload $data): void
    {
        $user->setName(trim((string) $data->name));
        $user->setFirstname(trim((string) $data->firstname));
        $user->setEmail((string) $data->email);
        $user->setPhone($data->phoneOrEmpty());
        $user->setRoles($data->normalizedRoles());
        $user->setFaction($data->factionOrNull());
    }

    private function assertEmailAvailable(string $email, ?User $except = null): void
    {
        $existing = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existing && $existing !== $except) {
            throw new UserFacingException('Cet email est déjà utilisé');
        }
    }

    /**
     * Filtre les utilisateurs par rôle
     */
    public function filterUsers(?string $role = null): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('u')
            ->from(User::class, 'u');

        if ($role) {
            $qb->where('u.roles LIKE :role')
                ->setParameter('role', '%' . $role . '%');
        }

        return $qb->getQuery()->getResult();
    }
}
