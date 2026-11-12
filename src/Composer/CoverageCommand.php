<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Composer;

use Bluenostrum\PhpUnit\Configuration;
use Bluenostrum\PhpUnit\Settings;
use Bluenostrum\PhpUnit\Uncovered;
use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function getcwd;
use function implode;
use function sprintf;

use const PHP_BINARY;

/**
 * composer coverage: writes the configurations as composer phpunit does, then runs PHPUnit on
 * var/phpunit.xml, on the suite the settings name, with Xdebug in coverage mode, the code's
 * coverage-ignore annotations disabled, and HTML and Clover reports under var/coverage; then fails,
 * listing them, unless the tests execute every statement of the coverage source.
 */
#[AsCommand(
    name: 'coverage',
    description: 'Runs PHPUnit with coverage reports under var/coverage, failing unless every line is covered',
)]
final class CoverageCommand extends BaseCommand
{
    /** @param ProcessExecutor|null $executor What runs PHPUnit; Composer's own, writing to the IO, when null. */
    public function __construct(private readonly ProcessExecutor|null $executor = null)
    {
        parent::__construct();
    }

    /** Fails, listing every statement no test executed, unless the tests cover them all. */
    private function check(): int
    {
        $root = getcwd();

        try {
            $uncovered = Uncovered::in($root === false ? '.' : $root);
        } catch (RuntimeException $runtimeException) {
            $this->getIO()->writeError(sprintf('<error>%s</error>', $runtimeException->getMessage()));

            return Command::FAILURE;
        }

        if ($uncovered === []) {
            $this->getIO()->write('<info>The tests cover every line of the coverage source.</info>');

            return Command::SUCCESS;
        }

        $this->getIO()->writeError(sprintf(
            "<error>The tests leave lines of the coverage source uncovered (report under var/coverage):</error>\n- %s",
            implode("\n- ", $uncovered),
        ));

        return Command::FAILURE;
    }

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

        $status = ($this->executor ?? new ProcessExecutor($this->getIO()))->executeTty([
            ...$command,
            '--disable-coverage-ignore',
            '--coverage-html',
            'var/coverage',
            '--coverage-clover',
            Uncovered::REPORT,
        ]);

        return $status === 0 ? $this->check() : $status;
    }
}
