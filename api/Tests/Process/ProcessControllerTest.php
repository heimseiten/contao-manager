<?php

declare(strict_types=1);

/*
 * This file is part of Contao Manager.
 *
 * (c) Contao Association
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ManagerApi\Tests\Process;

use Contao\ManagerApi\Process\ProcessController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class ProcessControllerTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir().'/contao-manager-process-'.bin2hex(random_bytes(4));
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->workDir);
    }

    public function testRunningProcessWithRecentHeartbeatIsRunning(): void
    {
        $this->writeProcessFiles(time());

        $process = ProcessController::restore($this->workDir, 'composer-install');

        $this->assertTrue($process->isRunning());
        $this->assertFalse($process->isTerminated());
    }

    public function testProcessWithoutHeartbeatIsTerminated(): void
    {
        $this->writeProcessFiles(time() - 300);

        $process = ProcessController::restore($this->workDir, 'composer-install');

        $this->assertFalse($process->isRunning());
        $this->assertTrue($process->isTerminated());
        $this->assertFalse($process->isSuccessful());
        $this->assertTrue($process->hasBeenSignaled());
    }

    public function testOrphanedProcessCanBeDeleted(): void
    {
        $this->writeProcessFiles(time() - 300);

        $process = ProcessController::restore($this->workDir, 'composer-install');
        $process->delete();

        $this->assertFileDoesNotExist($this->workDir.'/composer-install.set.json');
        $this->assertFileDoesNotExist($this->workDir.'/composer-install.get.json');
    }

    public function testDoesNotTerminateProcessIfChildIsStillAlive(): void
    {
        if (!\function_exists('posix_kill')) {
            $this->markTestSkipped('The posix extension is not available.');
        }

        $this->writeProcessFiles(time() - 300, getmypid());

        $process = ProcessController::restore($this->workDir, 'composer-install');

        $this->assertTrue($process->isRunning());
    }

    private function writeProcessFiles(int $heartbeat, int|null $pid = null): void
    {
        $set = $this->workDir.'/composer-install.set.json';
        $get = $this->workDir.'/composer-install.get.json';

        file_put_contents($set, json_encode([
            'id' => 'composer-install',
            'commandline' => ['composer', 'install'],
            'cwd' => $this->workDir,
            'status' => Process::STATUS_STARTED,
        ]));

        file_put_contents($get, json_encode([
            'cwd' => $this->workDir,
            'timeout' => 300,
            'idleTimeout' => null,
            'pid' => $pid,
            'status' => Process::STATUS_STARTED,
        ]));

        touch($set, $heartbeat);
        touch($get, $heartbeat);
    }
}
