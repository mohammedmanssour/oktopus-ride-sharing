<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every class in an Exceptions folder has a name that ends in Exception, such as TariffImmutableException.
 */
class ExceptionClassesEndInExceptionTest extends TestCase
{
    use ScansPhpFiles;

    #[Test]
    public function every_exception_class_name_ends_in_exception(): void
    {
        $root = dirname(__DIR__, 3);

        $violations = [
            ...$this->misnamedExceptionsIn($root.'/app'),
            ...$this->misnamedExceptionsIn($root.'/Modules'),
        ];

        $this->assertSame([], $violations, 'Name exception classes {Thing}{Problem}Exception, such as TariffImmutableException.');
    }

    #[Test]
    public function an_exception_class_without_the_suffix_is_caught(): void
    {
        $violations = $this->misnamedExceptionsIn(dirname(__DIR__, 2).'/Fixtures/Architecture');

        $this->assertCount(1, $violations);
        $this->assertStringContainsString('OrderIsLocked.php OrderIsLocked', $violations[0]);
    }

    /**
     * @return list<string>
     */
    private function misnamedExceptionsIn(string $directory): array
    {
        $violations = [];

        foreach ($this->phpFiles($directory) as $path) {
            if (! str_contains($path, DIRECTORY_SEPARATOR.'Exceptions'.DIRECTORY_SEPARATOR)) {
                continue;
            }

            $tokens = array_values(array_filter(
                \PhpToken::tokenize((string) file_get_contents($path)),
                fn (\PhpToken $token): bool => ! $token->isIgnorable(),
            ));

            foreach ($tokens as $index => $token) {
                $name = $tokens[$index + 1] ?? null;

                if ($token->is(T_CLASS) && $name?->is(T_STRING) && ! str_ends_with($name->text, 'Exception')) {
                    $violations[] = "{$path} {$name->text}";
                }
            }
        }

        return $violations;
    }
}
