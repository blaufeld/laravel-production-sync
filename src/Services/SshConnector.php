<?php

namespace Blaufeld\ProductionSync\Services;

use Symfony\Component\Process\Process;

class SshConnector
{
    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function executeCommand(string $command): array
    {
        $sshCommand = $this->buildSshCommand($command);
        
        $process = Process::fromShellCommandline($sshCommand);
        $process->setTimeout(600); // 10 minutes timeout
        $process->run();

        return [
            'success' => $process->isSuccessful(),
            'output' => $process->getOutput(),
            'error' => $process->getErrorOutput(),
            'exit_code' => $process->getExitCode(),
        ];
    }

    public function uploadFile(string $localPath, string $remotePath): bool
    {
        $scpCommand = $this->buildScpUploadCommand($localPath, $remotePath);
        
        $process = Process::fromShellCommandline($scpCommand);
        $process->setTimeout(300);
        $process->run();

        return $process->isSuccessful();
    }

    public function downloadFile(string $remotePath, string $localPath): bool
    {
        $scpCommand = $this->buildScpDownloadCommand($remotePath, $localPath);
        
        $process = Process::fromShellCommandline($scpCommand);
        $process->setTimeout(300);
        $process->run();

        return $process->isSuccessful();
    }

    public function testConnection(): bool
    {
        $result = $this->executeCommand('echo "connection_test"');
        
        return $result['success'] && str_contains($result['output'], 'connection_test');
    }

    protected function buildSshCommand(string $command): string
    {
        $host = $this->config['host'];
        $user = $this->config['user'];
        
        return "ssh {$user}@{$host} '{$command}'";
    }

    protected function buildScpUploadCommand(string $localPath, string $remotePath): string
    {
        $host = $this->config['host'];
        $user = $this->config['user'];
        
        return "scp '{$localPath}' {$user}@{$host}:'{$remotePath}'";
    }

    protected function buildScpDownloadCommand(string $remotePath, string $localPath): string
    {
        $host = $this->config['host'];
        $user = $this->config['user'];
        
        return "scp {$user}@{$host}:'{$remotePath}' '{$localPath}'";
    }

    public function executeArtisanCommand(string $artisanCommand, array $options = []): array
    {
        $projectPath = $this->config['path'];
        $phpBinary = $this->config['php_binary'];
        
        $optionString = '';
        foreach ($options as $key => $value) {
            if ($value === true) {
                $optionString .= " --{$key}";
            } elseif ($value !== false && $value !== null) {
                $optionString .= " --{$key}='{$value}'";
            }
        }
        
        $command = "cd '{$projectPath}' && {$phpBinary} artisan {$artisanCommand}{$optionString}";
        
        return $this->executeCommand($command);
    }

    public function getRemoteFileSize(string $remotePath): int
    {
        $result = $this->executeCommand("stat -f%z '{$remotePath}' 2>/dev/null || stat -c%s '{$remotePath}' 2>/dev/null");
        
        if ($result['success'] && is_numeric(trim($result['output']))) {
            return (int) trim($result['output']);
        }
        
        return 0;
    }

    public function remoteFileExists(string $remotePath): bool
    {
        $result = $this->executeCommand("test -f '{$remotePath}' && echo 'exists'");
        
        return $result['success'] && str_contains($result['output'], 'exists');
    }

    public function deleteRemoteFile(string $remotePath): bool
    {
        $result = $this->executeCommand("rm -f '{$remotePath}'");
        
        return $result['success'];
    }
}