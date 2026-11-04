<?php

declare(strict_types=1);

use Bluenostrum\PhpUnit\Composer\Commands;
use Composer\Console\Application;

// Runs a command of the plugin from the working directory as "composer <command>" runs it in a
// project that installed the package: Composer's own application, with the plugin's commands
// added, since Composer activates installed plugins only. For the tests, and for this repository's
// own phpunit and coverage scripts. The application exits with the command's status.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$application = new Application();

$application->addCommands(new Commands()->getCommands());

$application->run();
