<?php

namespace Blaufeld\ProductionSync\Tests\Unit;

use Blaufeld\ProductionSync\Services\SshConnector;
use Blaufeld\ProductionSync\Tests\Support\TestCase;

class SshConnectorTest extends TestCase
{
    protected SshConnector $ssh;
    protected array $config;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->config = [
            'host' => 'test-server.com',
            'user' => 'testuser',
            'path' => '/var/www/html',
            'php_binary' => 'php',
        ];
        
        $this->ssh = new SshConnector($this->config);
    }

    /** @test */
    public function it_builds_ssh_command_correctly()
    {
        // Use reflection to test protected method
        $reflection = new \ReflectionClass($this->ssh);
        $method = $reflection->getMethod('buildSshCommand');
        $method->setAccessible(true);

        $command = 'echo "test"';
        $sshCommand = $method->invoke($this->ssh, $command);

        $expected = 'ssh testuser@test-server.com \'echo "test"\'';
        $this->assertEquals($expected, $sshCommand);
    }

    /** @test */
    public function it_builds_scp_upload_command_correctly()
    {
        $reflection = new \ReflectionClass($this->ssh);
        $method = $reflection->getMethod('buildScpUploadCommand');
        $method->setAccessible(true);

        $localPath = '/local/file.txt';
        $remotePath = '/remote/file.txt';
        
        $scpCommand = $method->invoke($this->ssh, $localPath, $remotePath);

        $expected = 'scp \'/local/file.txt\' testuser@test-server.com:\'/remote/file.txt\'';
        $this->assertEquals($expected, $scpCommand);
    }

    /** @test */
    public function it_builds_scp_download_command_correctly()
    {
        $reflection = new \ReflectionClass($this->ssh);
        $method = $reflection->getMethod('buildScpDownloadCommand');
        $method->setAccessible(true);

        $remotePath = '/remote/file.txt';
        $localPath = '/local/file.txt';
        
        $scpCommand = $method->invoke($this->ssh, $remotePath, $localPath);

        $expected = 'scp testuser@test-server.com:\'/remote/file.txt\' \'/local/file.txt\'';
        $this->assertEquals($expected, $scpCommand);
    }

    /** @test */
    public function it_builds_artisan_command_correctly()
    {
        $reflection = new \ReflectionClass($this->ssh);
        $buildSshMethod = $reflection->getMethod('buildSshCommand');
        $buildSshMethod->setAccessible(true);

        // Mock the executeCommand method to capture what would be executed
        $artisanCommand = 'backup:create';
        $options = [
            'sanitize' => true,
            'database-only' => true,
            'custom-option' => 'value',
        ];

        // Calculate expected command
        $expectedCommand = "cd '/var/www/html' && php artisan backup:create --sanitize --database-only --custom-option='value'";
        $expectedSshCommand = $buildSshMethod->invoke($this->ssh, $expectedCommand);

        // Create a mock SSH connector to test command building
        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with($expectedCommand)
            ->willReturn([
                'success' => true,
                'output' => 'Command executed successfully',
                'error' => '',
                'exit_code' => 0,
            ]);

        $result = $mockSsh->executeArtisanCommand($artisanCommand, $options);

        $this->assertTrue($result['success']);
    }

    /** @test */
    public function it_handles_boolean_options_in_artisan_commands()
    {
        $reflection = new \ReflectionClass($this->ssh);
        $buildSshMethod = $reflection->getMethod('buildSshCommand');
        $buildSshMethod->setAccessible(true);

        $artisanCommand = 'test:command';
        $options = [
            'flag1' => true,
            'flag2' => false,
            'option1' => 'value1',
            'option2' => null,
        ];

        $expectedCommand = "cd '/var/www/html' && php artisan test:command --flag1 --option1='value1'";

        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with($expectedCommand)
            ->willReturn(['success' => true, 'output' => '', 'error' => '', 'exit_code' => 0]);

        $mockSsh->executeArtisanCommand($artisanCommand, $options);
    }

    /** @test */
    public function it_can_mock_successful_connection_test()
    {
        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with('echo "connection_test"')
            ->willReturn([
                'success' => true,
                'output' => 'connection_test',
                'error' => '',
                'exit_code' => 0,
            ]);

        $result = $mockSsh->testConnection();
        $this->assertTrue($result);
    }

    /** @test */
    public function it_can_mock_failed_connection_test()
    {
        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with('echo "connection_test"')
            ->willReturn([
                'success' => false,
                'output' => '',
                'error' => 'Connection failed',
                'exit_code' => 1,
            ]);

        $result = $mockSsh->testConnection();
        $this->assertFalse($result);
    }

    /** @test */
    public function it_can_mock_remote_file_exists_check()
    {
        $remotePath = '/remote/test/file.txt';

        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with("test -f '{$remotePath}' && echo 'exists'")
            ->willReturn([
                'success' => true,
                'output' => 'exists',
                'error' => '',
                'exit_code' => 0,
            ]);

        $result = $mockSsh->remoteFileExists($remotePath);
        $this->assertTrue($result);
    }

    /** @test */
    public function it_can_mock_remote_file_size_check()
    {
        $remotePath = '/remote/test/file.txt';
        $expectedSize = 1024;

        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with("stat -f%z '{$remotePath}' 2>/dev/null || stat -c%s '{$remotePath}' 2>/dev/null")
            ->willReturn([
                'success' => true,
                'output' => (string) $expectedSize,
                'error' => '',
                'exit_code' => 0,
            ]);

        $result = $mockSsh->getRemoteFileSize($remotePath);
        $this->assertEquals($expectedSize, $result);
    }

    /** @test */
    public function it_returns_zero_for_nonexistent_remote_file_size()
    {
        $remotePath = '/remote/nonexistent/file.txt';

        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->willReturn([
                'success' => false,
                'output' => '',
                'error' => 'File not found',
                'exit_code' => 1,
            ]);

        $result = $mockSsh->getRemoteFileSize($remotePath);
        $this->assertEquals(0, $result);
    }

    /** @test */
    public function it_can_mock_file_deletion()
    {
        $remotePath = '/remote/test/file.txt';

        $mockSsh = $this->getMockBuilder(SshConnector::class)
            ->setConstructorArgs([$this->config])
            ->onlyMethods(['executeCommand'])
            ->getMock();

        $mockSsh->expects($this->once())
            ->method('executeCommand')
            ->with("rm -f '{$remotePath}'")
            ->willReturn([
                'success' => true,
                'output' => '',
                'error' => '',
                'exit_code' => 0,
            ]);

        $result = $mockSsh->deleteRemoteFile($remotePath);
        $this->assertTrue($result);
    }
}