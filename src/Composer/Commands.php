<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Composer\Command\BaseCommand;
use Composer\Plugin\Capability\CommandProvider;
use Override;

/** The commands the plugin provides. */
final class Commands implements CommandProvider
{
    /** @return list<BaseCommand> */
    #[Override]
    public function getCommands(): array
    {
        return [new PhpunitCommand(), new CoverageCommand()];
    }
}
