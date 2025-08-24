<?php

namespace Blaufeld\ProductionSync\Services;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class FileArchiver
{
    protected Filesystem $filesystem;
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->filesystem = new Filesystem();
        $this->config = $config;
    }

    public function createArchive(string $archivePath, array $directories = []): bool
    {
        $directories = $directories ?: $this->config['sync_directories'] ?? [];
        
        if (empty($directories)) {
            return true; // No directories to archive
        }

        $this->ensureDirectoryExists(dirname($archivePath));
        
        // Use tar with gzip compression for better performance and compatibility
        $command = $this->buildTarCommand($archivePath, $directories);
        
        $process = Process::fromShellCommandline($command);
        $process->setTimeout(300); // 5 minutes timeout
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException("Failed to create archive: " . $process->getErrorOutput());
        }

        return $this->filesystem->exists($archivePath);
    }

    public function extractArchive(string $archivePath, string $extractPath = null): bool
    {
        if (!$this->filesystem->exists($archivePath)) {
            throw new \RuntimeException("Archive file does not exist: {$archivePath}");
        }

        $extractPath = $extractPath ?: base_path();
        $this->ensureDirectoryExists($extractPath);

        $command = $this->buildExtractCommand($archivePath, $extractPath);
        
        $process = Process::fromShellCommandline($command);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException("Failed to extract archive: " . $process->getErrorOutput());
        }

        return true;
    }

    protected function buildTarCommand(string $archivePath, array $directories): string
    {
        $validDirectories = $this->filterExistingDirectories($directories);
        
        if (empty($validDirectories)) {
            // Create empty archive
            return "tar -czf '{$archivePath}' --files-from /dev/null";
        }

        $directoryList = implode("' '", $validDirectories);
        return "tar -czf '{$archivePath}' '{$directoryList}'";
    }

    protected function buildExtractCommand(string $archivePath, string $extractPath): string
    {
        return "tar -xzf '{$archivePath}' -C '{$extractPath}'";
    }

    protected function filterExistingDirectories(array $directories): array
    {
        $validDirectories = [];
        
        foreach ($directories as $directory) {
            $fullPath = base_path($directory);
            if ($this->filesystem->isDirectory($fullPath)) {
                $validDirectories[] = $directory;
            }
        }
        
        return $validDirectories;
    }

    protected function ensureDirectoryExists(string $path): void
    {
        if (!$this->filesystem->isDirectory($path)) {
            $this->filesystem->makeDirectory($path, 0755, true);
        }
    }

    public function getArchiveSize(string $archivePath): int
    {
        if (!$this->filesystem->exists($archivePath)) {
            return 0;
        }
        
        return $this->filesystem->size($archivePath);
    }

    public function deleteArchive(string $archivePath): bool
    {
        if ($this->filesystem->exists($archivePath)) {
            return $this->filesystem->delete($archivePath);
        }
        
        return true;
    }

    public function listArchiveContents(string $archivePath): array
    {
        if (!$this->filesystem->exists($archivePath)) {
            return [];
        }

        $process = Process::fromShellCommandline("tar -tzf '{$archivePath}'");
        $process->run();

        if (!$process->isSuccessful()) {
            return [];
        }

        return array_filter(explode("\n", $process->getOutput()));
    }
}