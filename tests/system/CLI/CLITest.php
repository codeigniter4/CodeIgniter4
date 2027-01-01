<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace CodeIgniter\CLI;

use CodeIgniter\CLI\Exceptions\CLIException;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockInputOutput;
use CodeIgniter\Test\PhpStreamWrapper;
use CodeIgniter\Test\StreamFilterTrait;
use ErrorException;
use Nexus\PHPUnit\Tachycardia\Attribute\TimeLimit;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use Tests\Support\CLI\RecordingInputOutput;

/**
 * @internal
 */
#[Group('Others')]
final class CLITest extends CIUnitTestCase
{
    use StreamFilterTrait;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('superglobals', new Superglobals());

        CLI::reset();
        CLI::init();
    }

    #[Override]
    protected function tearDown(): void
    {
        CLI::reset();

        parent::tearDown();
    }

    public function testNew(): void
    {
        $actual = new CLI();

        $this->assertInstanceOf(CLI::class, $actual);
    }

    public function testBeep(): void
    {
        CLI::beep();

        $this->assertSame("\x07", $this->getStreamFilterBuffer());
    }

    public function testBeep4(): void
    {
        CLI::beep(4);

        $this->assertSame("\x07\x07\x07\x07", $this->getStreamFilterBuffer());
    }

    public function testBeepIsSilencedByANullInputOutput(): void
    {
        CLI::setInputOutput(new NullInputOutput());

        CLI::beep();

        $this->assertSame('', $this->getStreamFilterBuffer());
    }

    public function testGetOutputReturnsTheSameInstanceUntilReset(): void
    {
        $output = CLI::getOutput();

        $this->assertSame($output, CLI::getOutput());
        $this->assertSame(CLI::getTerminal(), $output->getTerminal());

        CLI::reset();

        $this->assertNotSame($output, CLI::getOutput());
        $this->assertNotSame($output->getTerminal(), CLI::getTerminal());
    }

    public function testInitRebuildsTheOutput(): void
    {
        $output = CLI::getOutput();

        CLI::init();

        $this->assertNotSame($output, CLI::getOutput());
    }

    public function testSetOutputRebindsTheFacadeAndTheProgressBar(): void
    {
        CLI::showProgress(1, 20);

        $io = new MockInputOutput();
        CLI::setOutput(new Output($io, CLI::getTerminal()));

        CLI::write('after');
        CLI::showProgress(10, 20);

        $this->assertSame(
            PHP_EOL . 'after' . PHP_EOL . "[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL,
            $io->getOutput(),
        );
        $this->assertSame("[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL, $this->getStreamFilterBuffer());
    }

    public function testProgressBarSurvivesATemporaryOutputSwap(): void
    {
        CLI::showProgress(1, 20);
        CLI::redirectToStderr(static function (): void {
            CLI::write('aside');
        });
        CLI::showProgress(10, 20);

        $this->assertSame(
            "[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL
            . 'aside' . PHP_EOL
            . "\033[1A[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL,
            $this->getStreamFilterBuffer(),
        );
    }

    public function testRawFacadeWritesToStderrReachTheTransportUnchanged(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        $fwrite = $this->getPrivateMethodInvoker(CLI::class, 'fwrite');

        CLI::write('before');
        $fwrite(STDERR, 'raw');
        CLI::write('after');

        $this->assertSame([
            ['STDOUT', "\nbefore\n"],
            ['STDERR', 'raw'],
            ['STDOUT', "after\n"],
        ], $io->writes);
    }

    public function testSetOutputWithTheSameInstanceKeepsTheProgressBar(): void
    {
        CLI::showProgress(1, 20);
        CLI::setOutput(CLI::getOutput());
        CLI::showProgress(10, 20);

        $this->assertSame(
            "[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL .
            "\033[1A[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL,
            $this->getStreamFilterBuffer(),
        );
    }

    public function testSetOutputSwitchesTheTerminalWithIt(): void
    {
        $terminal = $this->createStub(Terminal::class);
        $terminal->method('getWidth')->willReturn(12);

        CLI::setOutput(new Output(new MockInputOutput(), $terminal));

        $this->assertSame($terminal, CLI::getTerminal());
        $this->assertSame(12, CLI::getWidth());
        $this->assertSame('1234 5678 90' . PHP_EOL . 'abc', CLI::wrap('1234 5678 90 abc'));
    }

    public function testRedirectToStderrAppliesToRawFacadeWrites(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        $fwrite = $this->getPrivateMethodInvoker(CLI::class, 'fwrite');

        $fwrite(STDOUT, 'before');
        CLI::redirectToStderr(static function () use ($fwrite): void {
            $fwrite(STDOUT, 'inside');
            CLI::beep();
        });
        $fwrite(STDOUT, 'after');

        $this->assertSame([
            ['STDOUT', 'before'],
            ['STDERR', 'inside'],
            ['STDERR', "\x07"],
            ['STDOUT', 'after'],
        ], $io->writes);
    }

    public function testSetInputOutputChangesTheTransportOfTheCurrentOutput(): void
    {
        $output = CLI::getOutput();
        $io     = new MockInputOutput();

        CLI::setInputOutput($io);

        $this->assertSame($output, CLI::getOutput());
        $this->assertSame($io, CLI::getInputOutput());
        $this->assertSame($io, $output->getInputOutput());

        CLI::resetInputOutput();

        $this->assertNotSame($io, $output->getInputOutput());
    }

    /**
     * This test waits for 2 seconds before last assertion so this
     * is naturally a "slow" test on the perspective of the default limit.
     */
    #[TimeLimit(2.5)]
    public function testWait(): void
    {
        $time = time();
        CLI::wait(1, true);
        $this->assertCloseEnough(1, time() - $time);

        $time = time();
        CLI::wait(1);
        $this->assertCloseEnough(1, time() - $time);
    }

    public function testWaitZero(): void
    {
        PhpStreamWrapper::register();
        PhpStreamWrapper::setContent(' ');

        // test the press any key to continue...
        $time = time();
        CLI::wait(0);

        PhpStreamWrapper::restore();

        $this->assertCloseEnough(0, time() - $time);
    }

    public function testPrompt(): void
    {
        PhpStreamWrapper::register();

        $expected = 'red';
        PhpStreamWrapper::setContent($expected);

        $output = CLI::prompt('What is your favorite color?');

        PhpStreamWrapper::restore();

        $this->assertSame($expected, $output);
    }

    public function testPromptInputNothing(): void
    {
        PhpStreamWrapper::register();

        $input = '';
        PhpStreamWrapper::setContent($input);

        $output = CLI::prompt('What is your favorite color?', 'red');

        PhpStreamWrapper::restore();

        $this->assertSame('red', $output);
    }

    public function testPromptInputZero(): void
    {
        PhpStreamWrapper::register();

        $input = '0';
        PhpStreamWrapper::setContent($input);

        $output = CLI::prompt('What is your favorite number?', '7');

        PhpStreamWrapper::restore();

        $this->assertSame('0', $output);
    }

    public function testPromptPassesPromptTextToInputReader(): void
    {
        $io = new RecordingInputOutput('red');
        CLI::setInputOutput($io);

        $output = CLI::prompt('What is your favorite color?');

        CLI::resetInputOutput();

        $this->assertSame('red', $output);
        $this->assertSame('What is your favorite color? : ', $io->receivedPrefix);
    }

    public function testPromptPassesDefaultOptionInPromptText(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        $output = CLI::prompt('What is your favorite color?', 'red');

        CLI::resetInputOutput();

        $this->assertSame('red', $output);
        $this->assertSame(
            sprintf('What is your favorite color?  [%s]: ', CLI::color('red', 'green')),
            $io->receivedPrefix,
        );
    }

    public function testPromptByKeyPassesPromptTextToInputReader(): void
    {
        $io = new RecordingInputOutput('1');
        CLI::setInputOutput($io);

        $output = CLI::promptByKey('Select your hobbies:', ['Playing game', 'Sleep', 'Badminton']);

        CLI::resetInputOutput();

        $this->assertSame('1', $output);
        $this->assertSame(
            PHP_EOL . sprintf('[%s, 1, 2]: ', CLI::color('0', 'green')),
            $io->receivedPrefix,
        );
    }

    public function testPromptByMultipleKeysPassesPromptTextToInputReader(): void
    {
        $io = new RecordingInputOutput('0,1');
        CLI::setInputOutput($io);

        $output = CLI::promptByMultipleKeys('Select your hobbies:', ['Playing game', 'Sleep', 'Badminton']);

        CLI::resetInputOutput();

        $this->assertSame([0 => 'Playing game', 1 => 'Sleep'], $output);
        $this->assertSame(
            'You can specify multiple values separated by commas.' . PHP_EOL
                . sprintf('[%s, 1, 2] : ', CLI::color('0', 'green')),
            $io->receivedPrefix,
        );
    }

    public function testGetPromptReadsThroughTheOutput(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['blue']);
        CLI::setInputOutput($io);

        $this->assertSame('blue', CLI::getPrompt()->ask('Color?'));
        $this->assertSame("Color? : blue\n", $io->getOutput());
    }

    public function testValidateIsDeprecatedInFavorOfPromptValidate(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Since v4.8.0, "CodeIgniter\\CLI\\CLI::validate()" is deprecated. Override "CodeIgniter\\CLI\\Prompt::validate()" instead.');

        $this->getPrivateMethodInvoker(CLI::class, 'validate')('Color', 'red', 'required');
    }

    public function testDeprecatedValidateStillReportsTheError(): void
    {
        $io = new MockInputOutput();
        CLI::setInputOutput($io);

        $superglobals = service('superglobals');
        $scream       = $superglobals->server('CODEIGNITER_SCREAM_DEPRECATIONS');
        $superglobals->unsetServer('CODEIGNITER_SCREAM_DEPRECATIONS');

        try {
            $validate = $this->getPrivateMethodInvoker(CLI::class, 'validate');

            $this->assertTrue($validate('Color', 'red', 'required'));
            $this->assertFalse($validate('Color', '', 'required'));
            $this->assertStringContainsString('The Color field is required.', $io->getOutput());
        } finally {
            if ($scream !== null) {
                $superglobals->setServer('CODEIGNITER_SCREAM_DEPRECATIONS', $scream);
            }
        }
    }

    public function testInputWritesPrefixToStdout(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['blue']);
        CLI::setInputOutput($io);

        $output = CLI::input('Name: ');

        CLI::resetInputOutput();

        $this->assertSame('blue', $output);
        $this->assertSame('Name: blue' . PHP_EOL, $io->getOutput());
    }

    public function testMarkAnsiNonPrintingWrapsEscapeSequences(): void
    {
        $wrap = $this->getPrivateMethodInvoker(new InputOutput(), 'markAnsiNonPrinting');

        $this->assertSame(
            "What is your favorite color?  [\x01\e[0;32m\x02red\x01\e[0m\x02]: ",
            $wrap(sprintf('What is your favorite color?  [%s]: ', CLI::color('red', 'green'))),
        );
        $this->assertSame('Name: ', $wrap('Name: '));
    }

    #[DataProvider('provideReadlinePromptDependsOnLibrary')]
    public function testReadlinePromptDependsOnLibrary(mixed $libraryVersion, ?string $expected): void
    {
        $build = $this->getPrivateMethodInvoker(new InputOutput(), 'readlinePrompt');

        $this->assertSame(
            $expected,
            $build(sprintf('What is your favorite color?  [%s]: ', CLI::color('red', 'green')), $libraryVersion),
        );
    }

    /**
     * @return iterable<string, array{0: mixed, 1: string|null}>
     */
    public static function provideReadlinePromptDependsOnLibrary(): iterable
    {
        yield 'GNU readline gets the prompt with non-printing markers' => [
            '8.2',
            "What is your favorite color?  [\x01\e[0;32m\x02red\x01\e[0m\x02]: ",
        ];

        yield 'libedit gets the raw prompt' => [
            'EditLine wrapper',
            "What is your favorite color?  [\e[0;32mred\e[0m]: ",
        ];

        // Official Windows builds use WinEditLine, which exposes no library version.
        yield 'WinEditLine gets no prompt so the caller writes it' => [null, null];
    }

    public function testReadlinePromptWithoutPrefixReturnsNull(): void
    {
        $build = $this->getPrivateMethodInvoker(new InputOutput(), 'readlinePrompt');

        $this->assertNull($build(null, '8.2'));
    }

    public function testPromptByKey(): void
    {
        PhpStreamWrapper::register();

        $input = '1';
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByKey('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $this->assertSame($input, $output);
    }

    public function testPromptByKeyInputNothing(): void
    {
        PhpStreamWrapper::register();

        $input = ''; // This is when you press the Enter key.
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByKey('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $expected = '0';
        $this->assertSame($expected, $output);
    }

    public function testPromptByKeyInputZero(): void
    {
        PhpStreamWrapper::register();

        $input = '0';
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByKey('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $this->assertSame($input, $output);
    }

    public function testPromptByMultipleKeys(): void
    {
        PhpStreamWrapper::register();

        $input = '0,1';
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByMultipleKeys('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $expected = [
            0 => 'Playing game',
            1 => 'Sleep',
        ];
        $this->assertSame($expected, $output);
    }

    public function testPromptByMultipleKeysInputNothing(): void
    {
        PhpStreamWrapper::register();

        $input = ''; // This is when you press the Enter key.
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByMultipleKeys('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $expected = [
            0 => 'Playing game',
        ];
        $this->assertSame($expected, $output);
    }

    public function testPromptByMultipleKeysInputZero(): void
    {
        PhpStreamWrapper::register();

        $input = '0';
        PhpStreamWrapper::setContent($input);

        $options = ['Playing game', 'Sleep', 'Badminton'];
        $output  = CLI::promptByMultipleKeys('Select your hobbies:', $options);

        PhpStreamWrapper::restore();

        $expected = [
            0 => 'Playing game',
        ];
        $this->assertSame($expected, $output);
    }

    public function testPromptByMultipleKeysAsksAgainForAMissingKeyBelowTheLast(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['1', '2']);
        CLI::setInputOutput($io);

        $output = CLI::promptByMultipleKeys('Select your hobbies:', [0 => 'Playing game', 2 => 'Badminton']);

        CLI::resetInputOutput();

        $this->assertSame([2 => 'Badminton'], $output);
        $this->assertSame(1, substr_count($io->getOutput(), 'Please select correctly.'));
    }

    public function testPromptByMultipleKeysAcceptsAKeyAboveTheLast(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['5']);
        CLI::setInputOutput($io);

        $output = CLI::promptByMultipleKeys('Select your hobbies:', [0 => 'Playing game', 5 => 'Sleep', 2 => 'Badminton']);

        CLI::resetInputOutput();

        $this->assertSame([5 => 'Sleep'], $output);
        $this->assertStringNotContainsString('Please select correctly.', $io->getOutput());
    }

    public function testPromptByMultipleKeysDefaultsToTheFirstKey(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['']);
        CLI::setInputOutput($io);

        $output = CLI::promptByMultipleKeys('Select your hobbies:', [2 => 'Badminton', 5 => 'Sleep']);

        CLI::resetInputOutput();

        $this->assertSame([2 => 'Badminton'], $output);
        $this->assertStringContainsString('[2, 5] : ', preg_replace('/\e\[[^m]+m/', '', $io->getOutput()) ?? '');
        $this->assertStringNotContainsString('Please select correctly.', $io->getOutput());
    }

    public function testInputReportsTheEndOfTheInput(): void
    {
        $io = new InputOutput();

        PhpStreamWrapper::register();
        PhpStreamWrapper::setContent('red');
        $io->input();
        $this->assertFalse($io->isAtEnd());

        PhpStreamWrapper::setContent('');
        $io->input();
        $this->assertTrue($io->isAtEnd());

        PhpStreamWrapper::restore();
    }

    /**
     * @param list<string>      $inputs
     * @param callable(): mixed $prompt
     */
    #[DataProvider('providePromptsStopAskingWhenTheInputEnds')]
    public function testPromptsStopAskingWhenTheInputEnds(array $inputs, callable $prompt): void
    {
        $io = new MockInputOutput();
        $io->setInputs($inputs);
        CLI::setInputOutput($io);

        $this->expectException(CLIException::class);
        $this->expectExceptionMessage('The input ended before a valid answer was given.');

        $prompt();
    }

    /**
     * @return iterable<string, array{list<string>, callable(): mixed}>
     */
    public static function providePromptsStopAskingWhenTheInputEnds(): iterable
    {
        yield 'prompt' => [[''], static fn (): string => CLI::prompt('Name', null, 'required')];

        yield 'promptByKey' => [['c'], static fn (): string => CLI::promptByKey('Pick:', ['a' => 'Apple', 'b' => 'Banana'], 'in_list[b]')];

        yield 'promptByMultipleKeys' => [['9'], static fn (): array => CLI::promptByMultipleKeys('Pick:', ['a' => 'Apple', 'b' => 'Banana'])];
    }

    public function testMockInputOutputKeepsAnEmptyAnswerBeforeTheLastAsAnEmptyLine(): void
    {
        $io = new MockInputOutput();
        $io->setInputs(['', 'red']);
        CLI::setInputOutput($io);

        $this->assertSame('red', CLI::prompt('Color', null, 'required'));
        $this->assertTrue($io->isAtEnd());
    }

    public function testNewLine(): void
    {
        $this->expectOutputString('');

        CLI::newLine();
    }

    public function testColorExceptionForeground(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid "foreground" color: "Foreground"');

        CLI::color('test', 'Foreground');
    }

    public function testColorExceptionBackground(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid "background" color: "Background"');

        CLI::color('test', 'white', 'Background');
    }

    public function testColorSupportOnNoColor(): void
    {
        $nocolor = getenv('NO_COLOR');
        putenv('NO_COLOR=1');
        CLI::init(); // force re-check on env

        $this->assertSame('test', CLI::color('test', 'white', 'green'));

        putenv($nocolor ? "NO_COLOR={$nocolor}" : 'NO_COLOR');
    }

    public function testColorSupportOnHyperTerminals(): void
    {
        $termProgram = getenv('TERM_PROGRAM');
        putenv('TERM_PROGRAM=Hyper');
        CLI::init(); // force re-check on env

        $this->assertSame("\033[1;37m\033[42m\033[4mtest\033[0m", CLI::color('test', 'white', 'green', 'underline'));

        putenv($termProgram ? "TERM_PROGRAM={$termProgram}" : 'TERM_PROGRAM');
    }

    public function testStreamSupports(): void
    {
        $this->assertTrue(CLI::streamSupports('stream_isatty', STDOUT));
        $this->assertSame(
            function_exists('sapi_windows_vt100_support'),
            CLI::streamSupports('sapi_windows_vt100_support', STDOUT),
        );
    }

    public function testColor(): void
    {
        $this->assertSame(
            "\033[1;37m\033[42m\033[4mtest\033[0m",
            CLI::color('test', 'white', 'green', 'underline'),
        );
    }

    public function testColorEmtpyString(): void
    {
        $this->assertSame(
            '',
            CLI::color('', 'white', 'green', 'underline'),
        );
    }

    public function testPrint(): void
    {
        CLI::print('test');

        $expected = 'test';
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testPrintForeground(): void
    {
        CLI::print('test', 'red');

        $expected = "\033[0;31mtest\033[0m";
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testPrintBackground(): void
    {
        CLI::print('test', 'red', 'green');

        $expected = "\033[0;31m\033[42mtest\033[0m";
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testWrite(): void
    {
        CLI::resetLastWrite();

        CLI::write('test');

        $expected = PHP_EOL . 'test' . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testWriteForeground(): void
    {
        CLI::write('test', 'red');

        $expected = PHP_EOL . "\033[0;31mtest\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testWriteForegroundWithColorBefore(): void
    {
        CLI::write(CLI::color('green', 'green') . ' red', 'red');

        $expected = PHP_EOL . "\033[0;32mgreen\033[0m\033[0;31m red\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testWriteForegroundWithColorAfter(): void
    {
        CLI::write('red ' . CLI::color('green', 'green'), 'red');

        $expected = PHP_EOL . "\033[0;31mred \033[0m\033[0;32mgreen\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5892
     */
    public function testWriteForegroundWithColorTwice(): void
    {
        CLI::write(
            CLI::color('green', 'green') . ' red ' . CLI::color('green', 'green'),
            'red',
        );

        $expected = PHP_EOL . "\033[0;32mgreen\033[0m\033[0;31m red \033[0m\033[0;32mgreen\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testWriteBackground(): void
    {
        CLI::write('test', 'red', 'green');

        $expected = PHP_EOL . "\033[0;31m\033[42mtest\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testResetLastWriteMakesTheNextWriteStartOnAFreshLine(): void
    {
        CLI::write('hello');
        CLI::resetLastWrite();
        CLI::write('world');

        $this->assertSame(PHP_EOL . 'hello' . PHP_EOL . PHP_EOL . 'world' . PHP_EOL, $this->getStreamFilterBuffer());
    }

    public function testWriteAfterPrintStartsOnAFreshLine(): void
    {
        CLI::write('hello');
        CLI::print('world');
        CLI::write('again');

        $this->assertSame(PHP_EOL . 'hello' . PHP_EOL . 'world' . PHP_EOL . 'again' . PHP_EOL, $this->getStreamFilterBuffer());
    }

    public function testWriteAfterPrintEndingInANewlineAddsNoBlankLine(): void
    {
        CLI::write('hello');
        CLI::print('world' . PHP_EOL);
        CLI::write('again');

        $this->assertSame(PHP_EOL . 'hello' . PHP_EOL . 'world' . PHP_EOL . 'again' . PHP_EOL, $this->getStreamFilterBuffer());
    }

    public function testError(): void
    {
        CLI::error('test');

        $expected = PHP_EOL . "\033[1;31mtest\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testErrorOutsideCliWritesToStdoutWithoutColor(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        is_cli(false);

        try {
            CLI::error('test');
        } finally {
            is_cli(true);
        }

        $this->assertSame([['STDOUT', "\ntest\n"]], $io->writes);
    }

    public function testMixedWriteError(): void
    {
        CLI::write('test 1');
        CLI::error('test 2');
        CLI::write('test 3');

        $this->assertSame(
            <<<'EOT'

                test 1
                test 2
                test 3

                EOT,
            preg_replace('/\e\[[^m]+m/u', '', $this->getStreamFilterBuffer()),
        );
    }

    public function testRedirectToStderrRoutesStdoutWritesOnlyWhileTheCallbackRuns(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        CLI::print('before');

        CLI::redirectToStderr(static function (): void {
            CLI::write('inside');
        });

        try {
            CLI::redirectToStderr(static function (): void {
                throw new RuntimeException('Callback failed.');
            });
        } catch (RuntimeException) {
        }

        CLI::write('after');

        $this->assertSame([
            ['STDOUT', 'before'],
            ['STDERR', "\ninside\n"],
            ['STDOUT', "\nafter\n"],
        ], $io->writes);
    }

    public function testRedirectToStderrDoesNotRedirectOutsideCli(): void
    {
        $io = new RecordingInputOutput();
        CLI::setInputOutput($io);

        is_cli(false);

        try {
            CLI::redirectToStderr(static function (): void {
                CLI::write('inside');
            });
        } finally {
            is_cli(true);
        }

        $this->assertSame([['STDOUT', "\ninside\n"]], $io->writes);
    }

    public function testRedirectToStderrUsesTheColorSupportOfStderr(): void
    {
        $superglobals = service('superglobals');
        $noColor      = $superglobals->server('NO_COLOR');

        $this->assertTrue(CLI::getOutput()->isDecorated());
        $superglobals->setServer('NO_COLOR', '1');

        try {
            CLI::redirectToStderr(static function (): void {
                CLI::write('inside', 'red');
            });
        } finally {
            if ($noColor === null) {
                $superglobals->unsetServer('NO_COLOR');
            } else {
                $superglobals->setServer('NO_COLOR', $noColor);
            }
        }

        CLI::write('after', 'red');

        $this->assertSame("\ninside\n\n\033[0;31mafter\033[0m\n", $this->getStreamFilterBuffer());
    }

    public function testRedirectToStderrRestoresThePreviousOutput(): void
    {
        $previous = CLI::getOutput();
        $inside   = null;

        CLI::redirectToStderr(static function () use (&$inside): void {
            $inside = CLI::getOutput();
        });

        $this->assertInstanceOf(Output::class, $inside);
        $this->assertNotSame($previous, $inside);
        $this->assertSame($previous, CLI::getOutput());
    }

    public function testErrorForeground(): void
    {
        CLI::error('test', 'purple');

        $expected = PHP_EOL . "\033[0;35mtest\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testErrorBackground(): void
    {
        CLI::error('test', 'purple', 'green');

        $expected = PHP_EOL . "\033[0;35m\033[42mtest\033[0m" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testShowProgress(): void
    {
        CLI::write('first.');
        CLI::showProgress(1, 20);
        CLI::showProgress(10, 20);
        CLI::showProgress(20, 20);
        CLI::write('second.');
        CLI::showProgress(1, 20);
        CLI::showProgress(10, 20);
        CLI::showProgress(20, 20);
        CLI::write('third.');
        CLI::showProgress(1, 20);

        $expected = PHP_EOL . 'first.' . PHP_EOL .
                    "[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL .
                    "\033[1A[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL .
                    "\033[1A[\033[32m##########\033[0m] 100% Complete" . PHP_EOL .
                    'second.' . PHP_EOL .
                    "[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL .
                    "\033[1A[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL .
                    "\033[1A[\033[32m##########\033[0m] 100% Complete" . PHP_EOL .
                    'third.' . PHP_EOL .
                    "[\033[32m#.........\033[0m]   5% Complete" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testShowProgressToleratesNegativeAndZeroValues(): void
    {
        CLI::showProgress(-5, 10);
        CLI::showProgress(1, 0);

        $expected = "[\033[32m#####.....\033[0m]  50% Complete" . PHP_EOL .
                    "[\033[32m##########\033[0m] 100% Complete" . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testShowProgressWithoutBar(): void
    {
        CLI::write('first.');
        CLI::showProgress(false, 20);
        CLI::showProgress(false, 20);
        CLI::showProgress(false, 20);

        $expected = PHP_EOL . 'first.' . PHP_EOL . "\007\007\007";
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    #[DataProvider('provideShowProgressExceedsTotalSteps')]
    public function testShowProgressExceedsTotalSteps(int $thisStep, int $totalSteps): void
    {
        CLI::showProgress($thisStep, $totalSteps);

        $this->assertSame("[\033[32m##########\033[0m] 100% Complete" . PHP_EOL, $this->getStreamFilterBuffer());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideShowProgressExceedsTotalSteps(): iterable
    {
        yield 'step exceeds total' => [11, 10];

        yield 'rounds above 10' => [105, 100];

        yield 'between 100 and 105 percent' => [104, 100];

        yield 'zero total steps' => [2, 0];

        yield 'negative total steps' => [2, -5];

        yield 'negative step exceeds total' => [-11, 10];

        yield 'min int step' => [PHP_INT_MIN, 10];

        yield 'min int step with max int total' => [PHP_INT_MIN, PHP_INT_MAX];

        yield 'min int plus one with max int total' => [PHP_INT_MIN + 1, PHP_INT_MAX];
    }

    public function testShowProgressContinuingPastTotalSteps(): void
    {
        CLI::showProgress(10, 10);
        CLI::showProgress(11, 10);
        CLI::showProgress(12, 10);

        $expected = "[\033[32m##########\033[0m] 100% Complete" . PHP_EOL
            . "\033[1A[\033[32m##########\033[0m] 100% Complete" . PHP_EOL
            . "\033[1A[\033[32m##########\033[0m] 100% Complete" . PHP_EOL;

        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testShowProgressZeroThenFalseDoesNotMoveCursorUp(): void
    {
        CLI::showProgress(0, 10);
        CLI::showProgress(false);

        $this->assertSame(
            "[\033[32m..........\033[0m]   0% Complete" . PHP_EOL . "\007",
            $this->getStreamFilterBuffer(),
        );
    }

    public function testWrap(): void
    {
        $this->assertSame('', CLI::wrap(''));
        $this->assertSame(
            '1234' . PHP_EOL . ' 5678' . PHP_EOL . ' 90' . PHP_EOL . ' abc' . PHP_EOL . ' de' . PHP_EOL . ' fghij' . PHP_EOL . ' 0987654321',
            CLI::wrap('1234 5678 90' . PHP_EOL . 'abc de fghij' . PHP_EOL . '0987654321', 5, 1),
        );
        $this->assertSame(
            '1234 5678 90' . PHP_EOL . '  abc de fghij' . PHP_EOL . '  0987654321',
            CLI::wrap('1234 5678 90' . PHP_EOL . 'abc de fghij' . PHP_EOL . '0987654321', 999, 2),
        );
        $this->assertSame(
            '1234 5678 90' . PHP_EOL . 'abc de fghij' . PHP_EOL . '0987654321',
            CLI::wrap('1234 5678 90' . PHP_EOL . 'abc de fghij' . PHP_EOL . '0987654321'),
        );
    }

    public function testParseCommand(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            'c',
        ]);
        service('superglobals')->setServer('argc', 3);
        CLI::init();

        $this->assertNull(CLI::getSegment(3));
        $this->assertSame('b', CLI::getSegment(1));
        $this->assertSame('c', CLI::getSegment(2));
        $this->assertSame('b/c', CLI::getURI());
        $this->assertSame([], CLI::getOptions());
        $this->assertEmpty(CLI::getOptionString());
        $this->assertSame(['b', 'c'], CLI::getSegments());
    }

    public function testParseCommandMixed(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            'c',
            'd',
            '--parm',
            'pvalue',
            'd2',
            'da-sh',
            '--fix',
            '--opt-in',
            'sure',
        ]);
        CLI::init();

        $this->assertNull(CLI::getSegment(7));
        $this->assertSame('b', CLI::getSegment(1));
        $this->assertSame('c', CLI::getSegment(2));
        $this->assertSame('d', CLI::getSegment(3));
        $this->assertSame(['b', 'c', 'd', 'd2', 'da-sh'], CLI::getSegments());
        $this->assertSame(['parm' => 'pvalue', 'fix' => null, 'opt-in' => 'sure'], CLI::getOptions());
        $this->assertSame('-parm pvalue -fix -opt-in sure ', CLI::getOptionString());
        $this->assertSame('-parm pvalue -fix -opt-in sure', CLI::getOptionString(false, true));
        $this->assertSame('--parm pvalue --fix --opt-in sure ', CLI::getOptionString(true));
        $this->assertSame('--parm pvalue --fix --opt-in sure', CLI::getOptionString(true, true));
    }

    public function testParseCommandOption(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            'c',
            '--parm',
            'pvalue',
            'd',
        ]);
        CLI::init();

        $this->assertSame(['parm' => 'pvalue'], CLI::getOptions());
        $this->assertSame('pvalue', CLI::getOption('parm'));
        $this->assertSame('-parm pvalue ', CLI::getOptionString());
        $this->assertSame('-parm pvalue', CLI::getOptionString(false, true));
        $this->assertSame('--parm pvalue ', CLI::getOptionString(true));
        $this->assertSame('--parm pvalue', CLI::getOptionString(true, true));
        $this->assertNull(CLI::getOption('bogus'));
        $this->assertSame(['b', 'c', 'd'], CLI::getSegments());
    }

    public function testParseCommandMultipleOptions(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            'c',
            '--parm',
            'pvalue',
            'd',
            '--p2',
            '--p3',
            'value 3',
        ]);
        CLI::init();

        $this->assertSame(['parm' => 'pvalue', 'p2' => null, 'p3' => 'value 3'], CLI::getOptions());
        $this->assertSame('pvalue', CLI::getOption('parm'));
        $this->assertTrue(CLI::getOption('p2'));
        $this->assertSame('-parm pvalue -p2 -p3 "value 3" ', CLI::getOptionString());
        $this->assertSame('-parm pvalue -p2 -p3 "value 3"', CLI::getOptionString(false, true));
        $this->assertSame('--parm pvalue --p2 --p3 "value 3" ', CLI::getOptionString(true));
        $this->assertSame('--parm pvalue --p2 --p3 "value 3"', CLI::getOptionString(true, true));
        $this->assertSame(['b', 'c', 'd'], CLI::getSegments());
    }

    public function testParseCommandMultipleAndArrayOptions(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            'c',
            '--p1',
            'value',
            'd',
            '--p2',
            '--p3',
            'value 3',
            '--p3',
            'value 3.1',
        ]);
        CLI::init();

        $this->assertSame(['p1' => 'value', 'p2' => null, 'p3' => ['value 3', 'value 3.1']], CLI::getOptions());
        $this->assertSame('value', CLI::getOption('p1'));
        $this->assertTrue(CLI::getOption('p2'));
        $this->assertSame('value 3.1', CLI::getOption('p3'));
        $this->assertSame(['value 3', 'value 3.1'], CLI::getRawOption('p3'));
        $this->assertSame('-p1 value -p2 -p3 "value 3" -p3 "value 3.1" ', CLI::getOptionString());
        $this->assertSame('-p1 value -p2 -p3 "value 3" -p3 "value 3.1"', CLI::getOptionString(false, true));
        $this->assertSame('--p1 value --p2 --p3 "value 3" --p3 "value 3.1" ', CLI::getOptionString(true));
        $this->assertSame('--p1 value --p2 --p3 "value 3" --p3 "value 3.1"', CLI::getOptionString(true, true));
        $this->assertSame(['b', 'c', 'd'], CLI::getSegments());
    }

    public function testParseCommandRepeatedFlagOption(): void
    {
        service('superglobals')->setServer('argv', [
            'ignored',
            'b',
            '--p1',
            '--p2',
            '--p2',
        ]);
        CLI::init();

        $this->assertSame(['p1' => null, 'p2' => [null, null]], CLI::getOptions());
        $this->assertTrue(CLI::getOption('p1'));
        $this->assertTrue(CLI::getRawOption('p1'));
        $this->assertTrue(CLI::getOption('p2'));
        $this->assertSame([null, null], CLI::getRawOption('p2'));
        $this->assertSame('-p1 -p2 -p2 ', CLI::getOptionString());
        $this->assertSame('--p1 --p2 --p2', CLI::getOptionString(true, true));
        $this->assertSame(['b'], CLI::getSegments());
    }

    /**
     * @param list<string> $options
     */
    #[DataProvider('provideGetOptionString')]
    public function testGetOptionString(array $options, string $optionString): void
    {
        service('superglobals')->setServer('argv', ['spark', 'b', 'c', ...$options]);
        CLI::init();

        $this->assertSame($optionString, CLI::getOptionString(true, true));
    }

    /**
     * @return iterable<array{0: list<string>, 1: string}>
     */
    public static function provideGetOptionString(): iterable
    {
        yield [
            ['--parm', 'pvalue'],
            '--parm pvalue',
        ];

        yield [
            ['--parm', 'p value'],
            '--parm "p value"',
        ];

        yield [
            ['--key', 'val1', '--key', 'val2', '--opt', '--bar'],
            '--key val1 --key val2 --opt --bar',
        ];
    }

    public function testWindow(): void
    {
        $this->assertGreaterThan(0, CLI::getHeight());
        $this->assertGreaterThan(0, CLI::getWidth());
        $this->assertSame(CLI::getTerminal()->getWidth(), CLI::getWidth());
    }

    #[RequiresOperatingSystem('Darwin|Linux')]
    public function testGenerateDimensionsDoesNotLeakSttyErrorToStderr(): void
    {
        $this->assertSame('', $this->captureGenerateDimensionsStderr());
    }

    #[RequiresOperatingSystem('Darwin|Linux')]
    public function testGenerateDimensionsDoesNotLeakTputErrorToStderrWhenTermIsUnset(): void
    {
        $env = getenv();
        unset($env['TERM']);

        $this->assertSame('', $this->captureGenerateDimensionsStderr($env));
    }

    /**
     * Spawns a child PHP process that calls `CLI::generateDimensions()` with
     * `STDIN` pointed at `/dev/null` (forcing the non-TTY code path), and
     * returns whatever it wrote to stderr.
     *
     * @param array<string, string>|null $env Environment for the child process.
     *                                        `null` inherits the parent env.
     */
    private function captureGenerateDimensionsStderr(?array $env = null): string
    {
        $code = <<<'PHP'
            require __DIR__ . '/system/Test/bootstrap.php';
            CodeIgniter\CLI\CLI::generateDimensions();
            PHP;

        $cmd = sprintf('%s -r %s < /dev/null', PHP_BINARY, escapeshellarg($code));

        $proc = proc_open(
            $cmd,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            ROOTPATH,
            $env,
        );
        $this->assertIsResource($proc);

        stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        return $stderr;
    }

    /**
     * @param list<array<array-key, mixed>> $tbody
     * @param list<string>                  $thead
     */
    #[DataProvider('provideTable')]
    public function testTable(array $tbody, array $thead, string $expected): void
    {
        CLI::table($tbody, $thead);

        $this->assertSame($this->getStreamFilterBuffer(), $expected);
    }

    /**
     * @return iterable<int, array{list<array<array-key, mixed>>, list<string>, string}>
     */
    public static function provideTable(): iterable
    {
        $head = [
            'ID',
            'Title',
        ];
        $oneRow = [
            [
                'id'  => 1,
                'foo' => 'bar',
            ],
        ];
        $manyRows = [
            [
                'id'  => 1,
                'foo' => 'bar',
            ],
            [
                'id'  => 2,
                'foo' => 'bar * 2',
            ],
            [
                'id'  => 3,
                'foo' => 'bar + bar + bar',
            ],
        ];

        return [
            [
                $oneRow,
                [],
                PHP_EOL .
                '+---+-----+' . PHP_EOL .
                '| 1 | bar |' . PHP_EOL .
                '+---+-----+' . PHP_EOL . PHP_EOL,
            ],
            [
                $oneRow,
                $head,
                PHP_EOL .
                '+----+-------+' . PHP_EOL .
                '| ID | Title |' . PHP_EOL .
                '+----+-------+' . PHP_EOL .
                '| 1  | bar   |' . PHP_EOL .
                '+----+-------+' . PHP_EOL . PHP_EOL,
            ],
            [
                $manyRows,
                [],
                PHP_EOL .
                '+---+-----------------+' . PHP_EOL .
                '| 1 | bar             |' . PHP_EOL .
                '| 2 | bar * 2         |' . PHP_EOL .
                '| 3 | bar + bar + bar |' . PHP_EOL .
                '+---+-----------------+' . PHP_EOL . PHP_EOL,
            ],
            [
                $manyRows,
                $head,
                PHP_EOL .
                '+----+-----------------+' . PHP_EOL .
                '| ID | Title           |' . PHP_EOL .
                '+----+-----------------+' . PHP_EOL .
                '| 1  | bar             |' . PHP_EOL .
                '| 2  | bar * 2         |' . PHP_EOL .
                '| 3  | bar + bar + bar |' . PHP_EOL .
                '+----+-----------------+' . PHP_EOL . PHP_EOL,
            ],
            // Multibyte letters
            [
                [
                    [
                        'id'  => 'ほげ',
                        'foo' => 'bar',
                    ],
                ],
                [
                    'ID',
                    'タイトル',
                ],
                PHP_EOL .
                '+------+----------+' . PHP_EOL .
                '| ID   | タイトル |' . PHP_EOL .
                '+------+----------+' . PHP_EOL .
                '| ほげ | bar      |' . PHP_EOL .
                '+------+----------+' . PHP_EOL . PHP_EOL,
            ],
        ];
    }

    public function testStrlen(): void
    {
        $this->assertSame(18, mb_strlen(CLI::color('success', 'green')));
        $this->assertSame(7, CLI::strlen(CLI::color('success', 'green')));
        $this->assertSame(0, CLI::strlen(null));
    }
}
