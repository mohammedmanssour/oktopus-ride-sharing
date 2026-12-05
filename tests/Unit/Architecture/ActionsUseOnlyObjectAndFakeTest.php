<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Actions use only the AsObject and AsFake traits of laravel-actions. A listener, job, command or
 * controller is its own class that calls the Action, never an Action trait such as AsListener.
 */
class ActionsUseOnlyObjectAndFakeTest extends TestCase
{
    use ScansPhpFiles;

    private const string FORBIDDEN_TRAITS = '/Lorisleiva\\\\Actions\\\\Concerns\\\\(AsAction|AsController|AsJob|AsListener|AsCommand)\b/';

    #[Test]
    public function app_code_never_uses_an_action_entry_point_trait(): void
    {
        $root = dirname(__DIR__, 3);

        $violations = [
            ...$this->forbiddenTraitsIn($root.'/app'),
            ...$this->forbiddenTraitsIn($root.'/Modules'),
        ];

        $this->assertSame([], $violations, 'Use only AsObject and AsFake; put a listener, job, command or controller in its own class that calls the Action.');
    }

    #[Test]
    public function a_use_of_as_listener_is_caught(): void
    {
        $violations = $this->forbiddenTraitsIn(dirname(__DIR__, 2).'/Fixtures/Architecture');

        $this->assertCount(1, $violations);
        $this->assertStringContainsString('UsesAsListener.php AsListener', $violations[0]);
    }

    /**
     * @return list<string>
     */
    private function forbiddenTraitsIn(string $directory): array
    {
        $violations = [];

        foreach ($this->phpFiles($directory) as $path) {
            preg_match_all(self::FORBIDDEN_TRAITS, (string) file_get_contents($path), $matches);

            foreach ($matches[1] as $trait) {
                $violations[] = "{$path} {$trait}";
            }
        }

        return $violations;
    }
}
