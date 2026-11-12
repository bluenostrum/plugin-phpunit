<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests\Composer;

/** What a command run in process left: its status, PHPUnit's output, and what the command wrote. */
final readonly class Ran
{
    public function __construct(public int $status, public string $phpunit, public string $messages)
    {
    }
}
