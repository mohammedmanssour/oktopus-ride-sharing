<?php

namespace Tests\Unit\Architecture;

/**
 * Lists the PHP files an architecture test scans, skipping test folders and dependencies.
 */
trait ScansPhpFiles
{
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
