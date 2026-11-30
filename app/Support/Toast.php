<?php

namespace App\Support;

/**
 * Flashes site notifications for the next page, rendered by <x-ui.toasts /> (resources/js/toasts.ts).
 * Pass translated text: the message is shown as is.
 */
final class Toast
{
    public const SESSION_KEY = 'toasts';

    public const TYPES = ['success', 'info', 'warning', 'error', 'reward'];

    public static function success(string $message, ?string $title = null): void
    {
        self::push('success', $message, $title);
    }

    public static function info(string $message, ?string $title = null): void
    {
        self::push('info', $message, $title);
    }

    public static function warning(string $message, ?string $title = null): void
    {
        self::push('warning', $message, $title);
    }

    public static function error(string $message, ?string $title = null): void
    {
        self::push('error', $message, $title);
    }

    /** $icon: a pixel icon name from App\View\PixelIcons, or an image URL (an item icon, a badge). */
    public static function reward(string $message, ?string $title = null, ?string $icon = null): void
    {
        self::push('reward', $message, $title, $icon);
    }

    public static function push(string $type, string $message, ?string $title = null, ?string $icon = null): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unknown toast type: {$type}");
        }

        $session = session();
        // The toasts flashed by the previous request are still readable here: start a new list rather than
        // carry them over a second time.
        $pending = in_array(self::SESSION_KEY, $session->get('_flash.new', []), true) ? $session->get(self::SESSION_KEY, []) : [];
        $pending[] = array_filter(['type' => $type, 'title' => $title, 'message' => $message, 'icon' => $icon], fn ($value) => $value !== null);
        $session->flash(self::SESSION_KEY, $pending);
    }
}
