<?php

namespace Tests\Base\Form;

use Base\Field\Type\PasswordType;
use Dom\HTMLDocument;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

/** Under a field, each sentence once: a password is checked by its field and by the account, "8 characters" was read twice. */
final class ErrorsRenderTest extends KernelTestCase
{
    protected function setUp(): void
    {
        if (!class_exists('App\\Kernel')) {
            self::markTestSkipped('Requires a host application (the omnibase harness).');
        }
        self::bootKernel();
    }

    public function testAPasswordRefusedTwiceForOneReasonSaysItOnce(): void
    {
        $user = new \App\Entity\User();
        $user->setEmail('ab@example.org');
        $form = static::getContainer()->get('form.factory')->createNamed('f', FormType::class, $user, ['csrf_protection' => false, 'data_class' => $user::class])
            ->add('plainPassword', PasswordType::class);
        $form->submit(['plainPassword' => ['plain' => 'ab', 'plain_repeater' => 'ab']]);

        $given = array_map(static fn ($error): string => $error->getMessage(), iterator_to_array($form->getErrors(true, true), false));
        self::assertNotSame($given, array_unique($given), 'the field and the account both check it');

        // Under the password, wherever the form keeps the messages of its two inputs.
        $said = [...$this->said($form->get('plainPassword')), ...$this->said($form)];
        self::assertSame(array_values(array_unique($said)), $said);
        self::assertSame([], array_diff($given, $said), 'and none is left out');
    }

    public function testDifferentSentencesAreAllSaid(): void
    {
        $form = static::getContainer()->get('form.factory')->createNamed('f', FormType::class, null, ['csrf_protection' => false])->add('name', TextType::class);
        $form->submit(['name' => '']);
        foreach (['Too short.', 'Too short.', 'No <b>digit</b>.', 'Already taken.'] as $message) {
            $form->get('name')->addError(new FormError($message));
        }

        self::assertSame(['Too short.', 'No <b>digit</b>.', 'Already taken.'], $this->said($form->get('name')));
    }

    /** @return list<string> the sentences printed for that field */
    private function said(FormInterface $form): array
    {
        $html = static::getContainer()->get('twig')->createTemplate('{{ form_errors(form) }}')->render(['form' => $form->createView()]);
        $said = [];
        foreach (HTMLDocument::createFromString('<!doctype html><body>'.$html, \LIBXML_NOERROR)->querySelectorAll('li') as $sentence) {
            $said[] = trim((string) $sentence->textContent);
        }

        return $said;
    }
}
