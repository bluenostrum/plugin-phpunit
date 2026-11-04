<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use JsonException;
use RuntimeException;

use function explode;
use function file_get_contents;
use function implode;
use function is_array;
use function is_readable;
use function json_decode;
use function sprintf;
use function str_replace;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;

/**
 * The project PHPUnit runs on: its composer.json and the settings under extra.bluenostrum.phpunit.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final readonly class Project
{
    /** @param array<mixed> $composer */
    private function __construct(
        public string $root,
        private array $composer,
    ) {
    }

    public static function at(string $root): self
    {
        $file = $root . '/composer.json';

        $json = is_readable($file) ? file_get_contents($file) : false;

        if ($json === false) {
            throw new RuntimeException(
                sprintf('No readable composer.json in %s; run it from the project root.', $root),
            );
        }

        try {
            $composer = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new RuntimeException(
                sprintf('%s is not valid JSON.', $file),
                $jsonException->getCode(),
                previous: $jsonException,
            );
        }

        if (! is_array($composer)) {
            throw new RuntimeException(sprintf('%s is not a JSON object.', $file));
        }

        return new self($root, $composer);
    }

    public function file(): string
    {
        return $this->root . '/composer.json';
    }

    /** @return array<mixed> the value when it is an array, else none */
    private function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * A path relative to the project root, "./tests/", "tests/." and "tests" alike, or null when it
     * is absolute or climbs out with "..". The root itself is "".
     */
    public static function relative(string $path): string|null
    {
        $path = str_replace('\\', '/', $path);

        if (str_starts_with($path, '/')) {
            return null;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                return null;
            }

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /** What extra.bluenostrum.phpunit holds, or null when composer.json sets nothing there. */
    public function settings(): mixed
    {
        $extra = $this->map($this->composer['extra'] ?? null);

        return $this->map($extra['bluenostrum'] ?? null)[Settings::KEY] ?? null;
    }
}
