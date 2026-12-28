<?php

namespace Tests\Base\Validator;

use Base\Validator\Constraints\Password;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** A password refused says what is asked, not what was typed: "at least 2 characters" was read for a password of 2, where 8 are needed. */
final class PasswordMessagesTest extends KernelTestCase
{
    /**
     * @param list<string> $messages
     *
     * @dataProvider messages
     */
    public function testARefusedPasswordSaysWhatIsAsked(string $locale, array $messages): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get('translator');
        $before = $translator->getLocale();

        try {
            $translator->setLocale($locale);
            $violations = self::getContainer()->get('validator')->validate('ab', new Password(min_strength: 4, min_length: 8));
        } finally {
            $translator->setLocale($before);
        }

        self::assertSame($messages, array_map(static fn ($violation): string => (string) $violation->getMessage(), iterator_to_array($violations)));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function messages(): iterable
    {
        yield 'en' => ['en', ['Password is expected to be 8 characters long.', 'Minimum required strength is 4.']];
        yield 'fr' => ['fr', ['Le mot de passe doit contenir au moins 8 caractères', 'Le mot de passe doit être au moins de force 4.']];
    }

    public function testAPasswordThatHasThemIsAccepted(): void
    {
        self::bootKernel();

        self::assertCount(0, self::getContainer()->get('validator')->validate('Abcdef-1', new Password(min_strength: 4, min_length: 8)));
    }
}
