<?php

namespace App\Tests\Service;

use App\Entity\Character;
use App\Entity\CharacterType;
use App\Entity\User;
use App\Repository\SkillRepository;
use App\Service\CharacterService;
use App\Service\RichTextSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CharacterServiceTest extends TestCase
{
    public function testArchiveMainCharacterSetsTypeArchived(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $skillRepository = $this->createMock(SkillRepository::class);
        $service = new CharacterService($em, $skillRepository, $this->createMock(LoggerInterface::class), new RichTextSanitizer(new HtmlSanitizer((new HtmlSanitizerConfig())->allowElement('p'))));

        $user = new User();
        $character = (new Character())
            ->setUser($user)
            ->setType(CharacterType::MAIN);

        $em->expects(self::once())->method('flush');

        $service->archiveMainCharacter($character, $user);

        self::assertSame(CharacterType::ARCHIVED, $character->getType());
    }

    public function testArchiveMainCharacterThrowsForNonMain(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $skillRepository = $this->createMock(SkillRepository::class);
        $service = new CharacterService($em, $skillRepository, $this->createMock(LoggerInterface::class), new RichTextSanitizer(new HtmlSanitizer((new HtmlSanitizerConfig())->allowElement('p'))));

        $user = new User();
        $character = (new Character())
            ->setUser($user)
            ->setType(CharacterType::SECONDARY);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Seul un personnage principal peut être archivé.');

        $service->archiveMainCharacter($character, $user);
    }

    public function testPromoteToMainSetsTypeMainForDraftWhenNoExistingMain(): void
    {
        $characterRepository = $this->createMock(ObjectRepository::class);
        $characterRepository
            ->method('findOneBy')
            ->willReturn(null);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Character::class)->willReturn($characterRepository);
        $em->expects(self::once())->method('flush');

        $skillRepository = $this->createMock(SkillRepository::class);
        $service = new CharacterService($em, $skillRepository, $this->createMock(LoggerInterface::class), new RichTextSanitizer(new HtmlSanitizer((new HtmlSanitizerConfig())->allowElement('p'))));

        $user = new User();
        $character = (new Character())
            ->setUser($user)
            ->setType(CharacterType::DRAFT);

        $service->promoteToMain($character, $user);

        self::assertSame(CharacterType::MAIN, $character->getType());
    }

    public function testPromoteToMainThrowsWhenExistingMain(): void
    {
        $existingMain = (new Character())->setType(CharacterType::MAIN);

        $characterRepository = $this->createMock(ObjectRepository::class);
        $characterRepository
            ->method('findOneBy')
            ->willReturn($existingMain);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Character::class)->willReturn($characterRepository);

        $skillRepository = $this->createMock(SkillRepository::class);
        $service = new CharacterService($em, $skillRepository, $this->createMock(LoggerInterface::class), new RichTextSanitizer(new HtmlSanitizer((new HtmlSanitizerConfig())->allowElement('p'))));

        $user = new User();
        $character = (new Character())
            ->setUser($user)
            ->setType(CharacterType::SECONDARY);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Vous avez déjà un personnage principal.');

        $service->promoteToMain($character, $user);
    }

    public function testPromoteToMainThrowsWhenCharacterNotOwnedByUser(): void
    {
        $characterRepository = $this->createMock(ObjectRepository::class);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Character::class)->willReturn($characterRepository);

        $skillRepository = $this->createMock(SkillRepository::class);
        $service = new CharacterService($em, $skillRepository, $this->createMock(LoggerInterface::class), new RichTextSanitizer(new HtmlSanitizer((new HtmlSanitizerConfig())->allowElement('p'))));

        $owner = new User();
        $otherUser = new User();
        $character = (new Character())
            ->setUser($owner)
            ->setType(CharacterType::DRAFT);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Vous n\'êtes pas autorisé à modifier ce personnage.');

        $service->promoteToMain($character, $otherUser);
    }
}

