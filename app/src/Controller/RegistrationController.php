<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Validator\StrongPassword;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $userPasswordHasher,
        EntityManagerInterface $entityManager,
        ValidatorInterface $validator
    ): Response {
        $user = new User();

        if ($request->isMethod('POST')) {

            // Valeurs non scalaires (ex. password[]=x) : traitées comme absentes
            $email = $this->scalarInput($request, 'email');
            $password = $this->scalarInput($request, 'password', false);
            $name = $this->scalarInput($request, 'name');
            $firstname = $this->scalarInput($request, 'firstname');

            // Vérification basique des données
            if ('' === $email || '' === $password || '' === $name || '' === $firstname) {
                $this->addFlash('error', 'Veuillez remplir tous les champs.');
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 127) {
                $this->addFlash('error', 'Veuillez entrer une adresse email valide.');
            } elseif (mb_strlen($name) > 127 || mb_strlen($firstname) > 127) {
                $this->addFlash('error', 'Le nom et le prénom ne peuvent pas dépasser 127 caractères.');
            } elseif (count($passwordErrors = $validator->validate($password, new StrongPassword())) > 0) {
                $this->addFlash('error', $passwordErrors[0]->getMessage());
            } elseif ($entityManager->getRepository(User::class)->findOneBy(['email' => $email])) {
                $this->addFlash('error', 'Cette adresse email est déjà utilisée.');
            } else {
                $user->setEmail($email);
                $user->setName($name);
                $user->setFirstname($firstname);
                $user->setPhone('');
                $user->setSocial('');

                // Hashage du mot de passe
                $hashedPassword = $userPasswordHasher->hashPassword(
                    $user,
                    $password
                );
                $user->setPassword($hashedPassword);

                // Sauvegarde en base de données
                $entityManager->persist($user);
                $entityManager->flush();

                // Redirection vers la page de connexion
                $this->addFlash('success', 'Votre compte a été créé avec succès !');
                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('registration/register.html.twig');
    }

    private function scalarInput(Request $request, string $key, bool $trim = true): string
    {
        $value = $request->request->all()[$key] ?? '';

        return is_string($value) ? ($trim ? trim($value) : $value) : '';
    }
}
