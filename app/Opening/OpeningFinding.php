<?php

namespace App\Opening;

/** One line of the opening check: `error` stops a player on the first evening, `warning` does not. */
final class OpeningFinding
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const ERROR = 'error';

    private function __construct(
        public readonly string $status,
        public readonly string $subject,
        public readonly string $message,
        public readonly ?string $fix = null,
    ) {}

    public static function ok(string $subject, string $message): self
    {
        return new self(self::OK, $subject, $message);
    }

    public static function warning(string $subject, string $message, string $fix): self
    {
        return new self(self::WARNING, $subject, $message, $fix);
    }

    public static function error(string $subject, string $message, string $fix): self
    {
        return new self(self::ERROR, $subject, $message, $fix);
    }
}
