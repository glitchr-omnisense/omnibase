<?php

namespace Tests\Base\Database\Mapping;

use Base\Database\Attribute\Alias;
use Base\Database\Mapping\EntityFields;
use PHPUnit\Framework\TestCase;

/**
 * An entity may carry the attribute of a package that is not installed (#[ApiResource] without API Platform):
 * its aliases are still read, also where an autoloader throws on a missing class, as Symfony's does while it
 * builds the container (cache:warmup stopped there, on every entity read after such a one).
 */
final class EntityFieldsAliasesTest extends TestCase
{
    public function testAliasesAreReadBesideAnAttributeWhoseClassIsNotInstalled(): void
    {
        $throwing = static function (string $class): void {
            if (str_starts_with($class, 'Missing\\')) {
                throw new \ReflectionException(\sprintf('Class "%s" not found.', $class));
            }
        };
        spl_autoload_register($throwing, true, true);
        try {
            $aliases = EntityFields::aliases(NoteWithAMissingAttribute::class);
        } finally {
            spl_autoload_unregister($throwing);
        }

        self::assertSame(['heading' => 'title', 'name' => 'title'], $aliases);
    }
}

#[\Missing\Package\Resource]
#[Alias(column: 'title', alias: 'heading')]
class NoteWithAMissingAttribute
{
    public ?string $title = null;

    #[\Missing\Package\Property]
    #[Alias('title')]
    public ?string $name = null;
}
