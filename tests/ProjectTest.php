<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests;

use Bluenostrum\PhpUnit\Project;
use JsonException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

#[CoversClass(Project::class)]
final class ProjectTest extends TestCase
{
    /** @return iterable<string, array{string, string|null}> */
    public static function providePaths(): iterable
    {
        yield 'plain' => ['tests', 'tests'];

        yield 'dot prefix and trailing slash' => ['./tests/', 'tests'];

        yield 'dot segment inside' => ['tests/./Unit', 'tests/Unit'];

        yield 'backslashes' => ['tests\\Unit', 'tests/Unit'];

        yield 'the root' => ['.', ''];

        yield 'absolute' => ['/tmp/tests', null];

        yield 'climbing out' => ['tests/../..', null];
    }

    #[TestDox('The settings and exclusions are what extra.bluenostrum.phpunit and .exclude hold, or null')]
    public function testReadsTheSettings(): void
    {
        $project = new TemporaryProject();

        $exclude = [['paths' => ['tests/Fixture'], 'reason' => 'R.']];

        $project->settings(['bootstrap' => 'tests/bootstrap.php'], $exclude);

        Assert::assertSame(['bootstrap' => 'tests/bootstrap.php'], Project::at($project->root)->settings());

        Assert::assertSame($exclude, Project::at($project->root)->exclude());

        Assert::assertSame($project->root . '/composer.json', Project::at($project->root)->file());

        $project->composer(['name' => 'acme/app']);

        Assert::assertNull(Project::at($project->root)->settings());

        Assert::assertNull(Project::at($project->root)->exclude());
    }

    #[TestDox('A composer.json that is not valid JSON is refused, naming the file and keeping the cause')]
    public function testRefusesInvalidJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '{');

        try {
            Project::at($project->root);

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame(
                sprintf('%s/composer.json is not valid JSON.', $project->root),
                $runtimeException->getMessage(),
            );

            Assert::assertInstanceOf(JsonException::class, $runtimeException->getPrevious());
        }
    }

    #[TestDox('A composer.json that is not a JSON object is refused')]
    public function testRefusesNonObjectJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '"text"');

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf('%s/composer.json is not a JSON object.', $project->root));

        Project::at($project->root);
    }

    #[DataProvider('providePaths')]
    #[TestDox('relative() normalises a path under the root and refuses one outside it: $_dataName')]
    public function testRelativeNormalisesPaths(string $path, string|null $relative): void
    {
        Assert::assertSame($relative, Project::relative($path));
    }

    #[TestDox('A project without a readable composer.json is refused')]
    public function testRequiresAComposerJson(): void
    {
        $project = new TemporaryProject();

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            'No readable composer.json in %s; run it from the project root.',
            $project->root,
        ));

        Project::at($project->root);
    }
}
