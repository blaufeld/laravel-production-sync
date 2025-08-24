# Laravel Production Sync

A Laravel package for syncing production data to local development environments using Artisan commands.

## Features

- 🔄 **Database sync** using Laravel's native DB facades (no mysqldump required)
- 📁 **File sync** with compressed archives
- 🔒 **Data sanitization** to remove sensitive information
- 🐳 **DDEV integration** for seamless local development
- 🔑 **SSH-based** remote execution (assumes working SSH connection)
- 📦 **Reusable** across multiple Laravel projects
- ⚡ **Chunked processing** for large databases
- 🛡️ **Safety backups** before sync operations

## Installation

1. Add the package to your project's composer.json:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "./packages/production-sync"
        }
    ],
    "require": {
        "blaufeld/laravel-production-sync": "*"
    }
}
```

2. Install the package:

```bash
composer install
```

3. Publish the configuration:

```bash
php artisan vendor:publish --provider="Blaufeld\ProductionSync\ProductionSyncServiceProvider"
```

4. Configure your production server in `config/production-sync.php` or via environment variables:

```env
PRODUCTION_HOST=your-production-server.com
PRODUCTION_USER=your-username
PRODUCTION_PATH=/path/to/your/laravel/project
PRODUCTION_PHP_BINARY=php
```

## Usage

### Create a Backup (works on both local and production)

```bash
# Full backup (database + files)
php artisan backup:create

# Database only
php artisan backup:create --database-only

# Files only  
php artisan backup:create --files-only

# With data sanitization
php artisan backup:create --sanitize
```

### Sync from Production (local development only)

```bash
# Full sync (creates local backup first, then pulls production data)
php artisan sync:pull-production

# Database only
php artisan sync:pull-production --database-only

# Files only
php artisan sync:pull-production --files-only

# Skip local backup (not recommended)
php artisan sync:pull-production --no-backup

# Skip confirmation prompts
php artisan sync:pull-production --force
```

## How it Works

1. **Local Safety Backup**: Creates backup of current local data
2. **Production Backup**: SSH to production and runs `php artisan backup:create`
3. **Download**: Downloads production backup files via SCP
4. **Local Import**: 
   - Database: Uses `ddev import-db` or native MySQL import
   - Files: Extracts archive to appropriate directories
5. **Cleanup**: Removes temporary backup files from production

## Configuration

Key configuration options in `config/production-sync.php`:

- **Production server connection** (host, user, path)
- **Backup retention** (how many backups to keep)
- **Sync directories** (which folders to include)
- **Data sanitization rules** (remove sensitive data)
- **DDEV integration** settings

## Data Sanitization

Configure sensitive data removal in production-sync.php:

```php
'sanitization' => [
    'enabled' => true,
    'tables' => [
        'users' => [
            'password' => null,        // Remove password column
            'remember_token' => null,  // Remove remember token
            'email' => 'dev@example.com', // Replace with placeholder
        ],
        'personal_access_tokens' => ['*'], // Exclude entire table
    ],
],
```

## Requirements

- Laravel 10.0+ or 11.0+
- PHP 8.1+
- SSH access to production server
- `tar` and `gzip` available on both systems
- Optional: DDEV for local development

## Security

- Uses your existing SSH key configuration
- No database passwords stored or transmitted
- Leverages Laravel's native database connections
- Data sanitization removes sensitive information

## License

MIT License