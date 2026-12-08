<?php

namespace App\Services\Monitoring;

/**
 * Hasil satu panggilan ke Sentry Web API.
 *
 * Semua pemanggil (dashboard & test) memakai objek ini agar kegagalan Sentry
 * tidak pernah menjadi exception yang merusak halaman: status, pesan, dan
 * waktu fetch selalu bisa ditampilkan sebagai state UI.
 */
final class SentryApiResult
{
    public const STATUS_OK = 'ok';

    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_UNAUTHORIZED = 'unauthorized';

    public const STATUS_FORBIDDEN = 'forbidden';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_RATE_LIMITED = 'rate_limited';

    public const STATUS_UNREACHABLE = 'unreachable';

    public const STATUS_SERVER_ERROR = 'server_error';

    /**
     * @param  array<mixed>|null  $data
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $status,
        public readonly ?array $data = null,
        public readonly ?string $message = null,
        public readonly ?int $statusCode = null,
        public readonly ?int $retryAfter = null,
        public readonly bool $fromCache = false,
        public readonly ?string $nextCursor = null,
        public readonly ?string $prevCursor = null,
        public readonly ?int $fetchedAt = null,
        public readonly ?int $total = null,
    ) {}

    public static function ok(
        array $data,
        bool $fromCache = false,
        ?string $nextCursor = null,
        ?int $fetchedAt = null,
        ?int $total = null,
        ?string $prevCursor = null,
    ): self {
        return new self(
            true,
            self::STATUS_OK,
            $data,
            null,
            200,
            null,
            $fromCache,
            $nextCursor,
            $prevCursor,
            $fetchedAt,
            $total
        );
    }

    public static function notConfigured(): self
    {
        return new self(
            false,
            self::STATUS_NOT_CONFIGURED,
            null,
            'Sentry API belum dikonfigurasi (SENTRY_AUTH_TOKEN, SENTRY_ORG, SENTRY_PROJECT, SENTRY_MONITORING_ENABLED).',
        );
    }

    public static function failure(
        string $status,
        string $message,
        ?int $statusCode = null,
        ?int $retryAfter = null,
    ): self {
        return new self(false, $status, null, $message, $statusCode, $retryAfter);
    }

    /**
     * @return array<mixed>
     */
    public function data(): array
    {
        return is_array($this->data) ? $this->data : [];
    }

    public function cacheAge(): ?int
    {
        if (! $this->fromCache || $this->fetchedAt === null) {
            return null;
        }

        return max(0, now()->getTimestamp() - $this->fetchedAt);
    }

    /**
     * Apakah kegagalan berasal dari konfigurasi/credential (bukan gangguan
     * sementara). Dipakai UI untuk membedakan "belum disiapkan" dari
     * "Sentry sedang bermasalah".
     */
    public function isConfigurationProblem(): bool
    {
        return in_array($this->status, [
            self::STATUS_NOT_CONFIGURED,
            self::STATUS_UNAUTHORIZED,
            self::STATUS_FORBIDDEN,
            self::STATUS_NOT_FOUND,
        ], true);
    }
}
