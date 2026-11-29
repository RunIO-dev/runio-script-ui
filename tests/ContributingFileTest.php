<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The README is for somebody who uses the library. It ships with the package, and a service that
 * hands documentation to AI assistants reads it whole: every command in it can come back as the
 * answer to "how do I set this up". "Build the website" was such an answer, for a website that the
 * package does not have.
 *
 * So what only somebody needs who works on the library itself, its tests and its website, stands in
 * CONTRIBUTING.md. The README says where that is.
 */
final class ContributingFileTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    public function testTheReadmeHasNoCommandForWorkOnTheLibraryItself(): void
    {
        preg_match_all('~^```[a-z]*\n(.*?)^```~ms', self::read('README.md'), $blocks);

        self::assertNotSame([], $blocks[1], 'the README has code blocks');
        foreach ($blocks[1] as $block) {
            self::assertDoesNotMatchRegularExpression('~phpunit|playwright|\bnpm (install|ci|run)\b~', $block, 'a command for CONTRIBUTING.md, not for the README');
        }
    }

    public function testTheReadmeSaysWhereTheFileIs(): void
    {
        self::assertStringContainsString('](CONTRIBUTING.md)', self::read('README.md'));
    }

    public function testTheFileSaysHowToRunEverySuiteAndHowToBuildTheWebsite(): void
    {
        $file = self::read('CONTRIBUTING.md');

        $commands = [
            'the unit tests' => 'php vendor/bin/phpunit',
            'the browser tests of the example tools' => "npx playwright test\n",
            'the tools inside Laravel and Symfony' => 'npx playwright test -c frameworks',
            'the checks of the trial with AI assistants' => 'npx playwright test -c assistants',
            'the build of the website' => 'npm run build',
        ];

        foreach ($commands as $what => $command) {
            self::assertStringContainsString($command, $file, 'how to run ' . $what);
        }
    }

    public function testWhatTheFileLinksToIsThere(): void
    {
        preg_match_all('~\]\((?!https?://|#)([^)#]+)~', self::read('CONTRIBUTING.md'), $links);

        self::assertNotSame([], $links[1], 'the file points to the README and to the notes of the suites');
        foreach ($links[1] as $path) {
            self::assertFileExists(self::ROOT . '/' . $path, 'CONTRIBUTING.md links to ' . $path);
        }
    }

    public function testTheFileStaysOutOfThePackage(): void
    {
        // The folders that it is about (e2e, site, tests) are not in the package either.
        self::assertMatchesRegularExpression('~^/CONTRIBUTING\.md\s+export-ignore$~m', self::read('.gitattributes'));
    }

    private static function read(string $path): string
    {
        self::assertFileExists(self::ROOT . '/' . $path);

        return (string) file_get_contents(self::ROOT . '/' . $path);
    }
}
