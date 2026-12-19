<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Process;
use ChernegaSergiy\Gtk4Builder\ProcessException;

final class ProcessTest extends \PHPUnit\Framework\TestCase
{
    public function testCaptureReturnsStdoutWithoutShellInterpretation(): void
    {
        self::assertSame('$HOME; echo pwned', Process::capture(['printf', '%s', '$HOME; echo pwned']));
    }

    public function testEnvironmentVariablesAndCwdAreApplied(): void
    {
        $dir = tempDir();
        self::assertSame('bar', Process::capture(['sh', '-c', 'printf %s "$FOO"'], null, ['FOO' => 'bar']));
        self::assertSame(realpath($dir), Process::capture(['pwd', '-P'], $dir));
    }

    public function testNonZeroExitRaisesProcessException(): void
    {
        assertThrows(ProcessException::class, fn () => Process::capture(['false']), 'exit code 1');
    }

    public function testMissingToolRaisesAReadableError(): void
    {
        assertThrows(ProcessException::class, fn () => Process::run(['definitely-not-a-tool-xyz']), 'not found');
    }

    public function testWhichFindsBinaries(): void
    {
        self::assertTrue(Process::which('sh') !== null);
        self::assertSame(null, Process::which('definitely-not-a-tool-xyz'));
    }
}
