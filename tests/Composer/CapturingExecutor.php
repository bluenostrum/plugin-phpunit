<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests\Composer;

use Composer\Util\ProcessExecutor;
use Override;

use function is_string;

/**
 * Runs what a command hands executeTty() without a terminal, keeping its standard output, so a test
 * running the command in process reads what PHPUnit printed; with $runs false, runs nothing and
 * reports success, as a PHPUnit that passed without writing its reports would.
 */
final class CapturingExecutor extends ProcessExecutor
{
    public string $output = '';

    public function __construct(private readonly bool $runs = true)
    {
        parent::__construct();
    }

    /** @param string|non-empty-list<string> $command */
    #[Override]
    public function executeTty($command, string|null $cwd = null): int
    {
        if (! $this->runs) {
            return 0;
        }

        $output = '';

        $status = $this->execute($command, $output, $cwd);

        $this->output .= is_string($output) ? $output : '';

        return $status;
    }
}
