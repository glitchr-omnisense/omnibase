<?php

namespace Tests\Base\Form;

use Base\Field\Type\ArrayType;
use Base\Field\Type\BooleanType;
use Base\Field\Type\CollectionType;
use Base\Field\Type\DateTimePickerType;
use Base\Field\Type\FileType;
use Base\Field\Type\ImageType;
use Base\Field\Type\NumberType;
use Base\Field\Type\StockType;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * The entries of a collection and of an array as a browser reads them: the widget's own buttons are not what Enter
 * presses in a line of text (form.js, data-enter-ignore), and an entry holds the whole of its field and the button
 * that deletes it.
 */
class EntriesRenderTest extends KernelTestCase
{
    protected function setUp(): void
    {
        if (!class_exists('App\\Kernel')) {
            self::markTestSkipped('Requires a host application (the omnibase harness).');
        }
    }

    /** @return iterable<string, array{class-string, class-string, mixed}> */
    public static function lists(): iterable
    {
        foreach ([CollectionType::class, ArrayType::class] as $list) {
            foreach ([TextType::class => 'text', NumberType::class => 3, StockType::class => 3, BooleanType::class => true, DateTimePickerType::class => null, FileType::class => null, ImageType::class => null] as $entry => $value) {
                yield basename(strtr($list, '\\', '/')).' of '.basename(strtr($entry, '\\', '/')) => [$list, $entry, $value];
            }
        }
    }

    /**
     * @dataProvider lists
     */
    #[DataProvider('lists')]
    public function testEnterIgnoresTheButtonsOfTheWidget(string $list, string $entry, mixed $value): void
    {
        [$kind, $page, $added] = $this->read($list, $entry, $value);

        $this->assertNotNull($page->querySelector(".form-$kind-add-button[data-enter-ignore]"));
        foreach (null === $value ? [$added] : [$added, $page] as $where) {
            $this->assertNotNull($where->querySelector(".form-$kind-delete-button[data-enter-ignore]"));
            $this->assertNull($where->querySelector('button.accordion-button:not([data-enter-ignore])'));
        }
    }

    /**
     * @dataProvider lists
     */
    #[DataProvider('lists')]
    public function testAnEntryIsOneElementWithTheButtonThatDeletesIt(string $list, string $entry, mixed $value): void
    {
        [$kind, $page, $added] = $this->read($list, $entry, $value);

        $this->assertSame(1, $added->body->childElementCount);
        foreach (null === $value ? [$added] : [$added, $page] as $where) {
            $this->assertSame(1, $where->querySelectorAll(".form-$kind-delete-button")->length);
            $this->assertNotNull($where->querySelector(".form-$kind-item .form-$kind-delete-button"));
        }
    }

    /** @return array{string, HTMLDocument, HTMLDocument} the widget's name, the form, the entry its "Add" adds */
    private function read(string $list, string $entry, mixed $value): array
    {
        self::bootKernel();
        $form = static::getContainer()->get('form.factory')->createNamed('f', FormType::class, null, ['csrf_protection' => false])
            ->add('list', $list, ['entry_type' => $entry, 'allow_add' => true, 'allow_delete' => true, 'prototype' => true, 'data' => null === $value ? [] : [$value]]);
        $html = static::getContainer()->get('twig')->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);

        $kind = CollectionType::class === $list ? 'collection' : 'array';
        $page = HTMLDocument::createFromString('<!DOCTYPE html><body><form>'.$html.'</form>', \LIBXML_NOERROR);
        $added = $page->querySelector("[data-$kind-field]")?->getAttribute('data-prototype');
        $this->assertNotNull($added);

        return [$kind, $page, HTMLDocument::createFromString('<!DOCTYPE html><body>'.$added, \LIBXML_NOERROR)];
    }
}
