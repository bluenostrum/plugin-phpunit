<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Override;

/**
 * The Composer plugin: provides the phpunit and coverage commands to every repository that
 * installs the package, and nothing else; the commands write the configurations they run with.
 */
final class Plugin implements PluginInterface, Capable
{
    #[Override]
    public function activate(Composer $composer, IOInterface $io): void
    {
    }

    #[Override]
    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    /** @return array<class-string, class-string> */
    #[Override]
    public function getCapabilities(): array
    {
        return [CommandProvider::class => Commands::class];
    }

    #[Override]
    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }
}
