<?php

namespace App\Tests\Functional;

use App\Entity\Asset;
use App\Entity\AssetType;
use App\Entity\Character;
use App\Entity\CharacterAsset;
use App\Entity\Gear;
use App\Entity\Possession;
use App\Entity\RarityType;
use App\Entity\Skill;
use App\Entity\SkillLearned;
use App\Entity\CharacterType;
use App\Entity\ClassType;
use App\Entity\RoleType;
use App\Entity\User;
use App\Entity\ValidationType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base des tests fonctionnels qui ont besoin d'une base de données.
 *
 * Garde-fou : ces tests vident toutes les tables. Ils refusent donc de s'exécuter si la base
 * connectée n'est pas une base de test (nom finissant par `_test`, ajouté automatiquement par
 * Doctrine en environnement `test` via `dbname_suffix`). La base de développement n'est jamais touchée.
 *
 * Les utilisateurs et personnages sont créés par les fabriques ci-dessous, jamais lus depuis la base réelle.
 */
abstract class DatabaseWebTestCase extends WebTestCase
{
    private static bool $schemaReady = false;

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        // Environnement forcé : APP_ENV peut valoir `dev` dans le conteneur Docker de développement.
        $this->client = static::createClient(['environment' => 'test', 'debug' => true]);
        // Un seul noyau par test : tout se passe dans la transaction ouverte par setUp() puis annulée par tearDown().
        $this->client->disableReboot();
        $this->em = static::getContainer()->get('doctrine')->getManager();

        $dbName = (string) $this->em->getConnection()->getDatabase();
        if (!preg_match('/_test[A-Za-z0-9]*$/', $dbName)) {
            self::fail(sprintf('Refus d\'exécuter les tests fonctionnels sur la base "%s" : le nom doit finir par "_test".', $dbName));
        }

        $this->ensureSchema();
        // Chaque test s'exécute dans une transaction annulée à la fin : la base reste vide entre les tests.
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->em)) {
            $connection = $this->em->getConnection();
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->em->clear();
        }
        parent::tearDown();
    }

    /**
     * Crée le schéma à partir des entités, une fois par exécution de PHPUnit.
     * (Les migrations ne sont pas rejouées ici : `doctrine:migrations:migrate` est testé en CI/déploiement.)
     */
    private function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        self::$schemaReady = true;
    }

    /**
     * @param string[] $roles
     */
    protected function createUser(string $email, array $roles = [RoleType::ROLE_USER]): User
    {
        $user = (new User())
            ->setName('Nom')
            ->setFirstname(ucfirst(strstr($email, '@', true) ?: $email))
            ->setEmail($email)
            ->setPassword('not-a-real-hash')
            ->setRoles($roles)
            ->setPhone('0600000000')
            ->setSocial('-');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createPlayer(string $email = 'joueur@example.test'): User
    {
        return $this->createUser($email, [RoleType::ROLE_USER]);
    }

    protected function createOrga(string $email = 'orga@example.test'): User
    {
        return $this->createUser($email, [RoleType::ROLE_USER, RoleType::ROLE_ORGA]);
    }

    protected function createAdmin(string $email = 'admin@example.test'): User
    {
        return $this->createUser($email, [RoleType::ROLE_USER, RoleType::ROLE_ADMIN]);
    }

    protected function createCharacter(
        User $owner,
        string $name = 'Perso',
        CharacterType $type = CharacterType::MAIN,
        ValidationType $validation = ValidationType::NON_VALIDE,
    ): Character {
        $character = (new Character())
            ->setName($name)
            ->setDescription('Description')
            ->setBackground('Background')
            ->setClass(ClassType::RUNNERS)
            ->setFaction('Nomads')
            ->setNoteOrga('')
            ->setUser($owner)
            ->setType($type)
            ->setValidationType($validation);
        $this->em->persist($character);
        $this->em->flush();

        return $character;
    }

    protected function createGear(string $label = 'Pistolet'): Gear
    {
        $gear = (new Gear())->setLabel($label)->setBaseCost(2)->setDescription('d')->setShort('s')->setVisibility(true);
        $this->em->persist($gear);
        $this->em->flush();

        return $gear;
    }

    protected function createSkill(string $label = 'Hacking'): Skill
    {
        $skill = (new Skill())->setLabel($label)->setBaseCost(3)->setShort('s')->setDescription('d')->setVisibility(true);
        // Pas d'accesseur d'écriture : Doctrine enregistre un tableau vide comme NULL (colonne NOT NULL).
        foreach (['required_classes' => ['Runners'], 'required_factions' => ['Nomads']] as $property => $value) {
            (new \ReflectionProperty(Skill::class, $property))->setValue($skill, $value);
        }
        $this->em->persist($skill);
        $this->em->flush();

        return $skill;
    }

    protected function createAsset(string $label = 'Contact'): Asset
    {
        $asset = (new Asset())
            ->setType(AssetType::OBJECT)
            ->setIsCatalog(true)
            ->setLabel($label)
            ->setBaseCost(1)
            ->setDescription('d')
            ->setShort('s')
            ->setQuote('q')
            ->setRarity(RarityType::COMMUN)
            ->setRequiredClasses(['Runners'])
            ->setRequiredFactions(['Nomads'])
            ->setVisibility(true);
        $this->em->persist($asset);
        $this->em->flush();

        return $asset;
    }

    protected function giveGear(Character $character, Gear $gear): Possession
    {
        $possession = (new Possession())->setCharacter($character)->setGear($gear)->setCost(2)->setNote('')->setNoteOrga('')->setLocked(false);
        $this->em->persist($possession);
        $this->em->flush();

        return $possession;
    }

    protected function giveSkill(Character $character, Skill $skill): SkillLearned
    {
        $learned = (new SkillLearned())->setCharacter($character)->setSkill($skill)->setCost(3)->setNote('')->setNoteOrga('')->setLocked(false);
        $this->em->persist($learned);
        $this->em->flush();

        return $learned;
    }

    protected function giveAsset(Character $character, Asset $asset): CharacterAsset
    {
        $owned = (new CharacterAsset())->setCharacter($character)->setAsset($asset)->setCost(1)->setQuantity(1)->setNote('')->setNoteOrga('')->setLocked(false);
        $this->em->persist($owned);
        $this->em->flush();

        return $owned;
    }

    /**
     * Requête avec un corps brut et un Content-Type imposés (JSON cassé, mauvais type de contenu...), jeton CSRF valide.
     */
    protected function requestRaw(string $method, string $uri, string $body, ?string $contentType = 'application/json'): void
    {
        $server = ['HTTP_X_CSRF_TOKEN' => $this->fetchCsrfToken()];
        if (null !== $contentType) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        $this->client->request($method, $uri, [], [], $server, $body);
    }

    /** @return array<string, mixed> */
    protected function jsonResponse(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data, 'Réponse JSON attendue : '.$this->client->getResponse()->getContent());

        return $data;
    }

    /** Recharge une entité depuis la base (après une requête du client). */
    protected function reload(object $entity): ?object
    {
        $this->em->clear();

        return $this->em->find($entity::class, $entity->getId());
    }

    /**
     * Envoie une requête comme le fait le JS de l'application : en-tête `X-CSRF-Token` valide sur les méthodes
     * qui modifient des données (le jeton est lu dans la balise meta d'une page publique, avec la session du client).
     *
     * @param array<string, mixed>|null $json
     * @param string|null|false         $csrf  null : jeton valide ; false : aucun en-tête ; chaîne : jeton imposé
     */
    protected function request(string $method, string $uri, ?array $json = null, string|null|false $csrf = null): void
    {
        $server = null === $json ? [] : ['CONTENT_TYPE' => 'application/json'];
        if (!\in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && false !== $csrf) {
            $server['HTTP_X_CSRF_TOKEN'] = $csrf ?? $this->fetchCsrfToken();
        }

        $this->client->request(
            $method,
            $uri,
            [],
            [],
            $server,
            null === $json ? null : json_encode($json, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Jeton CSRF « api » de la session courante du client, lu comme le JS le lit (balise meta).
     */
    protected function fetchCsrfToken(): string
    {
        $crawler = $this->client->request('GET', '/pages/about');
        $token = $crawler->filter('meta[name="csrf-token"]')->attr('content');
        self::assertNotEmpty($token, 'Balise meta csrf-token absente.');

        return (string) $token;
    }

    protected function assertRedirectsToLogin(): void
    {
        $response = $this->client->getResponse();
        self::assertTrue($response->isRedirect(), sprintf('Redirection attendue, statut %d.', $response->getStatusCode()));
        self::assertStringEndsWith('/login', (string) $response->headers->get('Location'));
    }
}
