<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests\Composer;

use Bluenostrum\PhpUnit\Composer\Commands;
use Bluenostrum\PhpUnit\Composer\CoverageCommand;
use Bluenostrum\PhpUnit\Composer\PhpunitCommand;
use Bluenostrum\PhpUnit\Composer\Plugin;
use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Plugin\Capability\CommandProvider;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function array_map;
use function get_debug_type;

#[CoversClass(Plugin::class)]
#[CoversClass(Commands::class)]
final class PluginTest extends TestCase
{
    #[TestDox('The plugin provides the phpunit and coverage commands and does nothing on activation')]
    public function testProvidesTheCommands(): void
    {
        $plugin = new Plugin();

        $composer = new Composer();

        $plugin->activate($composer, new NullIO());

        $plugin->deactivate($composer, new NullIO());

        $plugin->uninstall($composer, new NullIO());

        Assert::assertSame([CommandProvider::class => Commands::class], $plugin->getCapabilities());

        Assert::assertSame(
            [PhpunitCommand::class, CoverageCommand::class],
            array_map(get_debug_type(...), new Commands()->getCommands()),
        );

        Assert::assertSame('phpunit', new PhpunitCommand()->getName());

        Assert::assertSame('coverage', new CoverageCommand()->getName());
    }
}
