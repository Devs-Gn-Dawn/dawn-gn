<?php

namespace App\Tests\Functional;

use App\Entity\Allergy;
use App\Entity\EmergencyContact;
use App\Entity\Note;
use App\Entity\Registration;
use App\Entity\User;

/**
 * Les données du compte (allergies, notes, contacts d'urgence, inscriptions) d'un joueur
 * ne doivent être modifiables que par lui-même (IDOR).
 */
class AccountAccessTest extends DatabaseWebTestCase
{
    private User $owner;
    private User $intruder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createPlayer('proprietaire@example.test');
        $this->intruder = $this->createPlayer('intrus@example.test');
    }

    public function testAnotherPlayerCannotEditOrDeleteAnAllergy(): void
    {
        $allergy = (new Allergy())->setName('Arachides')->setUser($this->owner);
        $this->em->persist($allergy);
        $this->em->flush();
        $id = $allergy->getId();

        $this->client->loginUser($this->intruder);
        $this->request('POST', "/api/allergy/$id/edit", ['name' => 'Piraté']);
        self::assertResponseStatusCodeSame(403);

        $this->request('POST', "/api/allergy/$id/delete");
        self::assertResponseStatusCodeSame(403);

        $this->em->clear();
        self::assertSame('Arachides', $this->em->find(Allergy::class, $id)?->getName());
    }

    public function testAnotherPlayerCannotEditOrDeleteANote(): void
    {
        $note = (new Note())->setTitle('Titre')->setContent('Contenu privé')->setUser($this->owner)->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($note);
        $this->em->flush();
        $id = $note->getId();

        $this->client->loginUser($this->intruder);
        $this->request('POST', "/api/note/$id/edit", ['title' => 'Piraté', 'content' => 'Piraté']);
        self::assertResponseStatusCodeSame(403);

        $this->request('POST', "/api/note/$id/delete");
        self::assertResponseStatusCodeSame(403);

        $this->em->clear();
        self::assertSame('Contenu privé', $this->em->find(Note::class, $id)?->getContent());
    }

    public function testAnotherPlayerCannotEditOrDeleteAnEmergencyContact(): void
    {
        $contact = (new EmergencyContact())->setName('Maman')->setPhone('0102030405')->setUser($this->owner);
        $this->em->persist($contact);
        $this->em->flush();
        $id = $contact->getId();

        $this->client->loginUser($this->intruder);
        $this->request('POST', "/account/emergency-contact/$id/edit", ['name' => 'Piraté', 'phone' => '0612345678']);
        self::assertResponseStatusCodeSame(404);

        $this->request('POST', "/account/emergency-contact/$id/delete");
        self::assertResponseStatusCodeSame(404);

        $this->em->clear();
        self::assertSame('Maman', $this->em->find(EmergencyContact::class, $id)?->getName());
    }

    public function testAnotherPlayerCannotEditARegistration(): void
    {
        $registration = $this->createRegistration($this->owner);
        $id = $registration->getId();

        $this->client->loginUser($this->intruder);
        $this->request('POST', "/account/registration/$id/edit", ['event' => 'dawn39', 'ticket' => 'TICKET-PIRATE']);

        self::assertResponseStatusCodeSame(403);
        $this->em->clear();
        $stored = $this->em->find(Registration::class, $id);
        self::assertSame('dawn40', $stored?->getEvent());
        self::assertSame('TICKET-1', $stored?->getHelloassoTicket());
    }

    public function testOwnerCanEditItsRegistration(): void
    {
        $registration = $this->createRegistration($this->owner);

        $this->client->loginUser($this->owner);
        $this->request('POST', '/account/registration/'.$registration->getId().'/edit', ['event' => 'dawn39', 'ticket' => 'TICKET-2']);

        self::assertResponseIsSuccessful();
    }

    public function testOrgaCanEditAnyRegistration(): void
    {
        $registration = $this->createRegistration($this->owner);

        $this->client->loginUser($this->createOrga());
        $this->request('POST', '/account/registration/'.$registration->getId().'/edit', ['event' => 'dawn39', 'ticket' => 'TICKET-3']);

        self::assertResponseIsSuccessful();
    }

    public function testPlayerCannotRegisterSomeoneElse(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', '/account/registration/add', ['event' => 'dawn40', 'ticket' => 'T-1', 'userId' => $this->owner->getId()]);

        $this->em->clear();
        $registrations = $this->em->getRepository(Registration::class)->findAll();
        foreach ($registrations as $registration) {
            self::assertSame($this->intruder->getId(), $registration->getUser()?->getId(), 'Une inscription a été créée pour un autre joueur.');
        }
    }

    private function createRegistration(User $user): Registration
    {
        $registration = (new Registration())->setEvent('dawn40')->setHelloassoTicket('TICKET-1')->setUser($user);
        $this->em->persist($registration);
        $this->em->flush();

        return $registration;
    }
}
