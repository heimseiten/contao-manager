<?php

declare(strict_types=1);

/*
 * This file is part of Contao Manager.
 *
 * (c) Contao Association
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ManagerApi\Tests\TaskOperation\Composer;

use Contao\ManagerApi\Composer\Environment;
use Contao\ManagerApi\I18n\Translator;
use Contao\ManagerApi\Process\ConsoleProcessFactory;
use Contao\ManagerApi\Process\ProcessController;
use Contao\ManagerApi\Task\TaskConfig;
use Contao\ManagerApi\TaskOperation\Composer\InstallOperation;
use PHPUnit\Framework\TestCase;

class InstallOperationTest extends TestCase
{
    public function testRestartsAFailedInstallProcess(): void
    {
        $failed = $this->createConfiguredMock(ProcessController::class, [
            'isTerminated' => true,
            'isSuccessful' => false,
            'hasBeenSignaled' => true,
            'getTermSignal' => 9,
            'getOutput' => 'Installing dependencies from lock file',
            'getExitCode' => 137,
            'getCommandLine' => 'composer install',
        ]);

        $failed
            ->expects($this->once())
            ->method('delete')
        ;

        $restarted = $this->createConfiguredMock(ProcessController::class, ['isRunning' => true]);

        $processFactory = $this->createConfiguredMock(ConsoleProcessFactory::class, [
            'restoreBackgroundProcess' => $failed,
            'createManagerConsoleBackgroundProcess' => $restarted,
        ]);

        /** @var array<string, mixed> $state */
        $state = [];

        $taskConfig = $this->createMock(TaskConfig::class);
        $taskConfig
            ->method('getState')
            ->willReturnCallback(
                static function (string $key, $default = null) use (&$state) {
                    return $state[$key] ?? $default;
                },
            )
        ;

        $taskConfig
            ->method('setState')
            ->willReturnCallback(
                static function (string $key, $value) use (&$state): void {
                    $state[$key] = $value;
                },
            )
        ;

        $operation = new InstallOperation(
            $processFactory,
            $taskConfig,
            $this->createMock(Environment::class),
            $this->createMock(Translator::class),
        );

        $this->assertTrue($operation->isRunning());
        $this->assertSame(1, $state['install-retry'] ?? null);

        $output = (string) ($state['install-output'] ?? '');

        $this->assertStringContainsString('# Composer install attempt 1', $output);
        $this->assertStringContainsString('Installing dependencies from lock file', $output);
        $this->assertStringContainsString('[SIGKILL]', $output);
    }
}
