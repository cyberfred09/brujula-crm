<?php
declare(strict_types=1);

namespace App\Domain\User;

defined('APP_ENTRY') || exit;

final class LoginResult
{
    /** @param array<string, mixed>|null $user */
    private function __construct(
        public readonly bool $ok,
        public readonly ?array $user = null,
        public readonly int $retryAfter = 0,
    ) {
    }

    /** @param array<string, mixed> $user */
    public static function success(array $user): self
    {
        return new self(true, $user);
    }

    public static function failed(): self
    {
        return new self(false);
    }

    public static function throttled(int $retryAfter): self
    {
        return new self(false, null, max(1, $retryAfter));
    }

    public function isThrottled(): bool
    {
        return $this->retryAfter > 0;
    }
}
