<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use RuntimeException;

use function implode;
use function sprintf;

/**
 * Thrown when the project's composer.json would weaken the shared PHPUnit configuration, with every
 * problem at once, one line each with its fix. The commands stop with it before they write
 * anything under var/.
 */
final class InvalidSettings extends RuntimeException
{
    /** @param non-empty-list<string> $problems */
    public static function of(string $file, array $problems): self
    {
        return new self(sprintf(
            "%s weakens the PHPUnit configuration:\n- %s",
            $file,
            implode("\n- ", $problems),
        ));
    }
}
