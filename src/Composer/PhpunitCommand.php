<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Bluenostrum\Composer\Values;
use Bluenostrum\PhpUnit\Configuration;
use Bluenostrum\PhpUnit\Run;
use Bluenostrum\PhpUnit\Settings;
use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function array_key_exists;
use function array_keys;
use function implode;
use function sprintf;

use const PHP_BINARY;

/**
 * composer phpunit: writes the project's var/phpunit.xml, and a var/phpunit-<name>.xml per named
 * configuration, from the shared settings and extra.bluenostrum.phpunit, then runs PHPUnit on the
 * main one without coverage, on the suite the settings name. --testsuite picks another declared
 * suite, --configuration runs a named configuration, --fail-on-skipped fails a run that skips a
 * test, and --write-configuration only writes the files, for a script that runs PHPUnit elsewhere.
 * No option changes what the configurations hold, so nothing weakens a run.
 */
#[AsCommand(
    name: 'phpunit',
    description: 'Writes var/phpunit.xml from the shared configuration and composer.json, and runs PHPUnit on it',
)]
final class PhpunitCommand extends BaseCommand
{
    /** @param ProcessExecutor|null $executor What runs PHPUnit; Composer's own, writing to the IO, when null. */
    public function __construct(private readonly ProcessExecutor|null $executor = null)
    {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('testsuite', null, InputOption::VALUE_REQUIRED, 'Run this declared test suite')
            ->addOption('configuration', null, InputOption::VALUE_REQUIRED, 'Run this named configuration')
            ->addOption('fail-on-skipped', null, InputOption::VALUE_NONE, 'Fail the run when a test is skipped')
            ->addOption('write-configuration', null, InputOption::VALUE_NONE, 'Only write the configurations');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $settings = Phpunit::configure($this->getIO());

        if (! $settings instanceof Settings) {
            return Command::INVALID;
        }

        if ($input->getOption('write-configuration') === true) {
            return Command::SUCCESS;
        }

        $name = $this->option($input, 'configuration');

        $run = $name === null ? $settings->main : $this->named($settings, $name);

        if (! $run instanceof Run) {
            return Command::INVALID;
        }

        $suite = $this->suite($input, $run, $name === null ? $settings->testsuite : null);

        if ($suite === false) {
            return Command::INVALID;
        }

        $phpunit = Phpunit::binary($this->requireComposer(), $this->getIO());

        if ($phpunit === null) {
            return Command::FAILURE;
        }

        $command = [
            PHP_BINARY,
            $phpunit,
            '--configuration',
            $name === null ? Configuration::FILE : Configuration::file($name),
            '--no-coverage',
        ];

        if ($suite !== null) {
            $command[] = '--testsuite=' . $suite;
        }

        if ($input->getOption('fail-on-skipped') === true) {
            $command[] = '--fail-on-skipped';
        }

        Platform::putEnv('XDEBUG_MODE', 'off');

        return ($this->executor ?? new ProcessExecutor($this->getIO()))->executeTty($command);
    }

    /** The named configuration, or null, with the error written, when the settings declare none of that name. */
    private function named(Settings $settings, string $name): Run|null
    {
        if (array_key_exists($name, $settings->configurations)) {
            return $settings->configurations[$name];
        }

        $this->getIO()->writeError(
            $settings->configurations === []
                ? sprintf(
                    '--configuration names "%s", but extra.bluenostrum.phpunit.configurations declares none.',
                    $name,
                )
                : sprintf(
                    '--configuration names "%s", which is no configuration: the configurations are %s.',
                    $name,
                    implode(', ', array_keys($settings->configurations)),
                ),
        );

        return null;
    }

    private function option(InputInterface $input, string $name): string|null
    {
        return Values::string($input->getOption($name));
    }

    /**
     * The suite to run: the option's, which the configuration must declare, else $default; false,
     * with the error written, when the option names no declared suite.
     */
    private function suite(InputInterface $input, Run $run, string|null $default): string|false|null
    {
        $suite = $this->option($input, 'testsuite');

        if ($suite === null) {
            return $default;
        }

        if (array_key_exists($suite, $run->suites)) {
            return $suite;
        }

        $this->getIO()->writeError(sprintf(
            '--testsuite names "%s", which is no test suite: the suites are %s.',
            $suite,
            implode(', ', array_keys($run->suites)),
        ));

        return false;
    }
}
