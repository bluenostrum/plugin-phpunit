<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

/**
 * A test suite as the settings declare it: its directories, the file suffix PHPUnit looks for in
 * them, and the paths inside them it leaves out, every path relative to the root.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final readonly class Suite
{
    /**
     * @param list<string> $directories
     * @param list<string> $exclude
     */
    public function __construct(
        public array $directories,
        public string|null $suffix,
        public array $exclude,
    ) {
    }
}
