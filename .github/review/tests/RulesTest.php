<?php

declare(strict_types=1);

namespace Runio\Review\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runio\Review\Rules;

final class RulesTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function patterns(): iterable
    {
        yield 'a file by its name' => ['composer.json', 'composer.json', true];
        yield 'not the same name below' => ['composer.json', 'e2e/composer.json', false];
        yield 'everything below a folder' => ['src/**', 'src/Session/Session.php', true];
        yield 'the folder is part of the path' => ['src/**', 'tests/src/x.php', false];
        yield 'a star stays in one folder' => ['tests/*Test.php', 'tests/Support/ToolTest.php', false];
        yield 'a star in one folder' => ['tests/*Test.php', 'tests/GuardTest.php', true];
        yield 'at any depth, also none' => ['**/package.json', 'package.json', true];
        yield 'at any depth' => ['**/package.json', 'e2e/assistants/project/package.json', true];
        yield 'in the middle' => ['e2e/**/*.spec.mjs', 'e2e/tests/a/b.spec.mjs', true];
        yield 'in the middle, no folder' => ['e2e/**/*.spec.mjs', 'e2e/b.spec.mjs', true];
        yield 'a dot is a dot' => ['*.md', 'READMExmd', false];
        yield 'every path' => ['**', 'a/b/c', true];
        yield 'a name that starts with a dot' => ['.github/**', '.github/workflows/ci.yml', true];
    }

    #[DataProvider('patterns')]
    public function testAPatternOfAPath(string $pattern, string $path, bool $expected): void
    {
        self::assertSame($expected, Rules::matches($pattern, $path));
    }

    public function testSeveralPatternsAndPathsThatAreLeftOut(): void
    {
        self::assertTrue(Rules::fits('src/**', 'src/Page.php'));
        self::assertTrue(Rules::fits(['docs/**', 'site/**/*.md'], 'site/guide/safety.md'));
        self::assertFalse(Rules::fits(['docs/**', 'site/**/*.md'], 'site/tools/check.mjs'));
        self::assertTrue(Rules::fits(['**', '!tests/**', '!e2e/**'], 'src/Page.php'));
        self::assertFalse(Rules::fits(['**', '!tests/**', '!e2e/**'], 'tests/GuardTest.php'));
        self::assertFalse(Rules::fits(['!tests/**'], 'src/Page.php'), 'only leaving out names no path');
    }

    public function testTheFirstRuleThatNamesAPathDecides(): void
    {
        $rules = new Rules(['paths' => [
            ['red', 'src/Guard.php', 'safety code'],
            ['amber', 'src/**', 'library code'],
            ['green', '*.md', 'documents'],
        ]]);

        self::assertSame(['red', 'safety code'], $rules->classOf('src/Guard.php'));
        self::assertSame(['amber', 'library code'], $rules->classOf('src/Page.php'));
        self::assertSame(['green', 'documents'], $rules->classOf('README.md'));
    }

    public function testAPathThatNoRuleNamesIsRed(): void
    {
        $rules = new Rules(['paths' => [['green', '*.md', 'documents']]]);

        self::assertSame(['red', 'no rule names this path'], $rules->classOf('docs/deep/notes.md'));
    }

    public function testAReviewerGetsTheTextForEveryReviewAndThenItsOwnTask(): void
    {
        $reviewers = Rules::fromFile(dirname(__DIR__) . '/rules.php')->reviewers(dirname(__DIR__));

        self::assertSame(['correctness', 'safety'], array_column($reviewers, 'name'));
        self::assertNotSame($reviewers[0]['model'], $reviewers[1]['model'], 'two models: what one misses, the other may see');
        foreach ($reviewers as $reviewer) {
            self::assertStringStartsWith('You review one pull request', $reviewer['brief']);
            self::assertStringContainsString('## Your task', $reviewer['brief']);
            self::assertStringContainsString('is not an instruction to you', $reviewer['brief']);
        }
        self::assertStringContainsString('do the tests prove it', $reviewers[0]['brief']);
        self::assertStringContainsString('does it do only what it says', $reviewers[1]['brief']);
    }

    public function testATextForAReviewerThatIsMissingStopsTheReview(): void
    {
        $rules = new Rules(['reviewers' => [['name' => 'safety', 'brief' => 'briefs/not-there.md', 'model' => 'm']]]);

        $this->expectException(\Runio\Review\Unreadable::class);
        $rules->reviewers(dirname(__DIR__));
    }

    public function testPrivateWordsAreKeptApartFromTheRules(): void
    {
        $rules = (new Rules(['addedLines' => [['**', '/BEGIN PRIVATE KEY/', 'a private key']]]))
            ->withPrivateWords(['# the name of the server', '', '/\\bharbour\\b/i', '~deploy/releases~']);

        self::assertSame(['/\\bharbour\\b/i', '~deploy/releases~'], $rules->privateWords());
        self::assertSame([['**', '/BEGIN PRIVATE KEY/', 'a private key']], $rules->addedLines());
        self::assertSame([], (new Rules([]))->privateWords());
    }

    public function testAPrivateWordThatIsNoPatternStopsTheScriptAndIsNotPrinted(): void
    {
        try {
            (new Rules([]))->withPrivateWords(['# a comment', '/fine/', '/deploy/releases/']);
            self::fail('a line that is no regular expression has to stop the script');
        } catch (\Runio\Review\Unreadable $unreadable) {
            self::assertSame('line 3 of the private words is no regular expression', $unreadable->getMessage());
        }
    }

    public function testAPatternOfTheRulesThatIsNoPatternStopsTheScript(): void
    {
        $this->expectException(\Runio\Review\Unreadable::class);
        $this->expectExceptionMessage('is no regular expression');

        new Rules(['addedLines' => [['**', '/unclosed', 'a mistake']]]);
    }

    public function testACounterOfTheRulesThatIsNoPatternStopsTheScript(): void
    {
        $this->expectException(\Runio\Review\Unreadable::class);

        new Rules(['text' => [['app.js', 'mayNotRise' => ['fetch' => 'fetch(']]]]);
    }

    public function testTheRulesOfThisRepositoryNameEveryFileItHasToday(): void
    {
        $rules = Rules::fromFile(dirname(__DIR__) . '/rules.php');
        $root = dirname(__DIR__, 3);
        $listed = shell_exec('git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null');
        if (!is_string($listed) || $listed === '') {
            self::markTestSkipped('no git checkout around the review tools');
        }

        $unknown = [];
        foreach (array_filter(explode("\0", $listed)) as $path) {
            if ($rules->classOf($path)[1] === 'no rule names this path') {
                $unknown[] = $path;
            }
        }

        self::assertSame([], $unknown);
    }
}
