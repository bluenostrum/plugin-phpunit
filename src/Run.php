<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

/**
 * What one written PHPUnit configuration holds besides the shared settings: the bootstrap, the
 * suites, the PHP settings, the coverage source, and for a named configuration the relaxations
 * the settings justify. Every path is relative to the root.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final readonly class Run
{
    /**
     * @param array<string, Suite>                 $suites
     * @param array<string, string>                $ini
     * @param array<string, string|int|float|bool> $const
     * @param array<string, string>                $env
     * @param list<string>                         $source        measured besides src
     * @param list<string>                         $excludeGroups
     */
    public function __construct(
        public string $bootstrap,
        public array $suites,
        public array $ini,
        public array $const,
        public array $env,
        public array $source,
        public bool $ordered = false,
        public bool $coverageMetadata = true,
        public array $excludeGroups = [],
    ) {
    }
}
