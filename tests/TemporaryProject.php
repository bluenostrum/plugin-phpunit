<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function file_put_contents;
use function is_dir;
use function json_encode;
use function mkdir;
use function random_bytes;
use function realpath;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/** A throwaway project directory for the settings and command tests, removed with the object. */
final readonly class TemporaryProject
{
    public string $root;

    public function __construct()
    {
        $directory = sprintf('%s/plugin-phpunit-project-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));

        mkdir($directory);

        $root = realpath($directory);

        if ($root === false) {
            throw new RuntimeException(sprintf('Could not resolve %s.', $directory));
        }

        $this->root = $root;
    }

    public function __destruct()
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() && ! $entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->root);
    }

    /** @param array<string, mixed> $composer */
    public function composer(array $composer): void
    {
        $this->write('composer.json', json_encode($composer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Writes composer.json with the settings under extra.bluenostrum.phpunit and the paths every
     * tool leaves out under extra.bluenostrum.exclude.
     */
    public function settings(mixed $settings, mixed $exclude = null): void
    {
        $this->composer(['extra' => ['bluenostrum' => ['phpunit' => $settings, 'exclude' => $exclude]]]);
    }

    public function write(string $file, string $content = '<?php'): void
    {
        $path = $this->root . '/' . $file;

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), recursive: true);
        }

        file_put_contents($path, $content);
    }
}
