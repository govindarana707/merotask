# MeroTask

A lightweight personal task manager foundation built with Core PHP and MySQL.

## Requirements

- PHP 8.1+ with PDO MySQL enabled
- MySQL 8.0+ (or a compatible MariaDB release)

## Setup

1. Create a MySQL database named `merotask` and a database user with access to it.
2. Copy `.env.example` to `.env` and set the database connection values. The application reads these values from `.env` or the process environment; `.env` is ignored by Git.
3. Import `database/schema.sql` into the `merotask` database.
4. Include `config/database.php` from PHP code to obtain a configured PDO connection.

The connection uses `utf8mb4`, exception-based errors, native prepared statements, and a UTC MySQL session. Database timestamps are stored as UTC. Use `App\Support\Timezone::toKathmandu()` when converting a stored UTC timestamp for display.

No dashboard or authentication flow is included in this foundation.
