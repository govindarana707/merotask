<?php

declare(strict_types=1);

namespace MeroTask\Support;

require_once __DIR__ . '/Security.php';

final class FlashNotifications
{
    private const SESSION_KEY = '_merotask_flash_notification';
    private const EVENTS = [
        'login_success' => ['target' => 'dashboard', 'message' => 'Welcome back!', 'type' => 'success'],
        'logout_success' => ['target' => 'login', 'message' => 'Logged out successfully.', 'type' => 'success'],
        'session_expired' => ['target' => 'login', 'message' => 'Your session has expired. Please log in again.', 'type' => 'warning'],
    ];

    public static function put(string $event): void
    {
        if (!isset(self::EVENTS[$event])) {
            throw new \InvalidArgumentException('The flash notification is not supported.');
        }
        SessionSecurity::start();
        $_SESSION[self::SESSION_KEY] = ['event' => $event, 'created' => time()];
    }

    public static function take(string $target): ?array
    {
        SessionSecurity::start();
        $flash = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($flash) || !is_string($flash['event'] ?? null)
            || !is_int($flash['created'] ?? null) || $flash['created'] > time()
            || time() - $flash['created'] > 300 || !isset(self::EVENTS[$flash['event']])) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }
        $notification = self::EVENTS[$flash['event']];
        if ($notification['target'] !== $target) {
            return null;
        }
        unset($_SESSION[self::SESSION_KEY]);
        return ['message' => $notification['message'], 'type' => $notification['type']];
    }
}
