<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests;

use Bluenostrum\PhpUnit\Uncovered;
use Override;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

#[CoversClass(Uncovered::class)]
final class UncoveredTest extends TestCase
{
    private TemporaryProject $project;

    /** @param array<int, array{string, int}> $lines line number => [type, count] */
    private function file(string $name, array $lines): string
    {
        $xml = '';

        foreach ($lines as $number => [$type, $count]) {
            $xml .= sprintf('<line num="%d" type="%s" count="%d"/>', $number, $type, $count);
        }

        return sprintf('<file name="%s">%s<metrics/></file>', $name, $xml);
    }

    private function report(string $files): void
    {
        $this->project->write(
            Uncovered::REPORT,
            sprintf("<?xml version=\"1.0\"?>\n<coverage><project>%s</project></coverage>\n", $files),
        );
    }

    #[Override]
    protected function setUp(): void
    {
        $this->project = new TemporaryProject();
    }

    #[TestDox('lists nothing when every statement ran, or when there is no statement')]
    public function testListsNothingWhenCovered(): void
    {
        $this->report($this->file($this->project->root . '/src/A.php', [4 => ['method', 0], 5 => ['stmt', 3]]));

        Assert::assertSame([], Uncovered::in($this->project->root));

        $this->report('');

        Assert::assertSame([], Uncovered::in($this->project->root));
    }

    #[TestDox("lists each file's unexecuted statements as ranges, files in path order, relative to the root")]
    public function testListsTheUncoveredStatements(): void
    {
        $root = $this->project->root;

        $this->report(
            $this->file($root . '/src/Z.php', [3 => ['stmt', 0]])
            . '<package name="Acme">'
            . $this->file($root . '/src/A.php', [
                5 => ['method', 0],
                6 => ['stmt', 0],
                7 => ['stmt', 0],
                8 => ['stmt', 1],
                9 => ['stmt', 0],
                11 => ['stmt', 0],
                12 => ['stmt', 0],
                13 => ['stmt', 0],
                15 => ['stmt', 0],
            ])
            . $this->file($root . '/src/Covered.php', [4 => ['method', 2], 5 => ['stmt', 2]])
            . '</package>'
            . $this->file($root . '-sibling/lib/B.php', [2 => ['stmt', 0]]),
        );

        Assert::assertSame(
            [$root . '-sibling/lib/B.php: 2', 'src/A.php: 6-7, 9, 11-13, 15', 'src/Z.php: 3'],
            Uncovered::in($root),
        );
    }

    #[TestDox('refuses a missing report')]
    public function testRefusesAMissingReport(): void
    {
        $this->expectExceptionObject(new RuntimeException(sprintf(
            '%s/var/coverage/clover.xml is missing: PHPUnit wrote no Clover report.',
            $this->project->root,
        )));

        Uncovered::in($this->project->root);
    }

    #[TestDox('refuses a report that holds no XML')]
    public function testRefusesAReportThatIsNoXml(): void
    {
        $this->project->write(Uncovered::REPORT, '<coverage>');

        $this->expectExceptionObject(new RuntimeException(sprintf(
            '%s/var/coverage/clover.xml is no Clover report: Premature end of data in tag coverage line 1.',
            $this->project->root,
        )));

        Uncovered::in($this->project->root);
    }
}
