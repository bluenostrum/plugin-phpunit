<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Bluenostrum\Composer\Project;
use Bluenostrum\PhpUnit\Configuration;
use Bluenostrum\PhpUnit\Settings;
use Composer\Composer;
use Composer\IO\IOInterface;
use RuntimeException;

use function getcwd;
use function is_file;
use function is_string;
use function sprintf;

/**
 * What both commands do before they run PHPUnit: write the configurations from the project's
 * composer.json, and find the PHPUnit executable under Composer's bin directory.
 *
 * @internal Not part of the package's API; the commands are.
 */
final readonly class Phpunit
{
    /** The PHPUnit executable, or null, with the error written, when it is not installed. */
    public static function binary(Composer $composer, IOInterface $io): string|null
    {
        $phpunit = self::directory($composer->getConfig()->get('bin-dir')) . '/phpunit';

        if (is_file($phpunit)) {
            return $phpunit;
        }

        $io->writeError(sprintf('<error>%s is missing: run composer install.</error>', $phpunit));

        return null;
    }

    /**
     * Writes the configurations of the project in the working directory and returns its settings,
     * or null, with the problems written, when they are refused or cannot be written.
     */
    public static function configure(IOInterface $io): Settings|null
    {
        $root = getcwd();

        try {
            return Configuration::write(Project::at($root === false ? '.' : $root));
        } catch (RuntimeException $runtimeException) {
            $io->writeError($runtimeException->getMessage());

            return null;
        }
    }

    /** Composer's bin directory, or vendor/bin when the configuration names none. */
    private static function directory(mixed $binDir): string
    {
        return is_string($binDir) ? $binDir : 'vendor/bin';
    }
}
