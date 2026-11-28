<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * App code grants roles only through GrantRole, never through spatie's assignRole() or syncRoles().
 * See docs/adr/0002-spatie-roles-with-atomic-grant.md.
 */
class RolesAreGrantedOnlyThroughGrantRoleTest extends TestCase
{
    #[Test]
    public function app_code_never_calls_spatie_role_writers(): void
    {
        $root = dirname(__DIR__, 3);

        $violations = [
            ...$this->forbiddenCallsIn($root.'/app'),
            ...$this->forbiddenCallsIn($root.'/Modules'),
        ];

        $this->assertSame([], $violations, 'Grant roles with GrantRole, not assignRole() or syncRoles().');
    }

    #[Test]
    public function a_call_to_assign_role_is_caught(): void
    {
        $violations = $this->forbiddenCallsIn(dirname(__DIR__, 2).'/Fixtures/Architecture');

        $this->assertCount(1, $violations);
        $this->assertStringContainsString('CallsAssignRole.php:14 assignRole()', $violations[0]);
    }

    /**
     * @return list<string>
     */
    private function forbiddenCallsIn(string $directory): array
    {
        $violations = [];

        foreach ($this->phpFiles($directory) as $path) {
            $tokens = array_values(array_filter(
                \PhpToken::tokenize((string) file_get_contents($path)),
                fn (\PhpToken $token): bool => ! $token->isIgnorable(),
            ));

            foreach ($tokens as $index => $token) {
                if (! $token->is(T_STRING) || ! in_array(strtolower($token->text), ['assignrole', 'syncroles'], true)) {
                    continue;
                }

                $isCalledOnSomething = ($tokens[$index - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]);
                $isFollowedByArguments = ($tokens[$index + 1] ?? null)?->text === '(';

                if ($isCalledOnSomething && $isFollowedByArguments) {
                    $violations[] = "{$path}:{$token->line} {$token->text}()";
                }
            }
        }

        return $violations;
    }

    /**
     * @return iterable<string>
     */
    private function phpFiles(string $directory): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            fn (\SplFileInfo $file): bool => ! ($file->isDir() && in_array($file->getFilename(), ['Tests', 'vendor', 'node_modules'], true)),
        ));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
