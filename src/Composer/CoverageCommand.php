<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Bluenostrum\PhpUnit\Configuration;
use Bluenostrum\PhpUnit\Settings;
use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use const PHP_BINARY;

/**
 * composer coverage: writes the configurations as composer phpunit does, then runs PHPUnit on
 * var/phpunit.xml, on the suite the settings name, with Xdebug in coverage mode and an HTML report
 * under var/coverage.
 */
#[AsCommand(
    name: 'coverage',
    description: 'Runs PHPUnit with an HTML coverage report under var/coverage',
)]
final class CoverageCommand extends BaseCommand
{
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $settings = Phpunit::configure($this->getIO());

        if (! $settings instanceof Settings) {
            return Command::INVALID;
        }

        $phpunit = Phpunit::binary($this->requireComposer(), $this->getIO());

        if ($phpunit === null) {
            return Command::FAILURE;
        }

        $command = [PHP_BINARY, '-d', 'memory_limit=2G', $phpunit, '--configuration', Configuration::FILE];

        if ($settings->testsuite !== null) {
            $command[] = '--testsuite=' . $settings->testsuite;
        }

        Platform::putEnv('XDEBUG_MODE', 'coverage');

        return new ProcessExecutor($this->getIO())->executeTty([...$command, '--coverage-html', 'var/coverage']);
    }
}
