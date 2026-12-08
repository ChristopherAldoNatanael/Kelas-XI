<?php

namespace App\Support\Monitoring;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

/**
 * Penyaring data sensitif untuk event Sentry.
 *
 * PetHeal menyimpan data kesehatan hewan, identitas pemilik, transaksi, dan
 * kredensial. SDK Sentry sudah diarahkan untuk tidak mengumpulkan PII, tetapi
 * exception payload tetap bisa memuat data lain: body request, query string,
 * variabel lokal frame, `extra`, atau isi SOAP yang ikut dalam pesan error.
 *
 * Kelas ini adalah lapisan terakhir sebelum event dikirim ("defense in depth").
 * Prinsipnya data minimization: bila ragu, buang.
 *
 * @see config/sentry.php (`before_send`, `before_breadcrumb`)
 */
final class SentrySanitizer
{
    private const REDACTED = '[Filtered]';

    /**
     * Nama kunci (sudah dinormalisasi: huruf kecil, tanpa `_`/`-`) yang isinya
     * tidak boleh meninggalkan server.
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password', 'passwd', 'katasandi', 'passphrase',
        'token', 'authorization', 'bearer', 'jwt', 'apikey', 'apisecret',
        'secret', 'privatekey', 'serverkey', 'clientkey', 'encryptionkey',
        'otp', 'verificationcode', 'resetcode',
        'cookie', 'sessionid', 'sessiontoken',
        'cardnumber', 'cardholder', 'creditcard', 'cvv', 'cvc', 'pin',
        'signature', 'signaturekey', 'merchantkey',
        // Rekam medis / isi klinis.
        'soap', 'subjective', 'objective', 'assessment', 'diagnosis',
        'prognosis', 'anamnesis', 'prescription', 'medicalrecord',
        'rekammedis', 'labresult', 'treatmentconsent', 'clinicalnote',
        // Identitas pribadi.
        'nik', 'ktp', 'npwp', 'firebaseuid', 'refundaccount',
    ];

    public static function scrubEvent(Event $event): Event
    {
        $event->setRequest(self::sanitizeRequest($event->getRequest()));

        $event->setExtra(self::scrubArray($event->getExtra()));

        foreach ($event->getContexts() as $name => $data) {
            // Konteks request dibangun ulang oleh sanitizeRequest; cookie &
            // response tidak pernah dikirim.
            if (in_array($name, ['request', 'cookies', 'response'], true)) {
                $event->setContext((string) $name, [
                    'filtered' => self::REDACTED,
                ]);

                continue;
            }
            $event->setContext((string) $name, self::scrubArray(is_array($data) ? $data : []));
        }

        $tags = [];
        foreach ($event->getTags() as $key => $value) {
            $tags[$key] = self::isSensitiveKey((string) $key)
                ? self::REDACTED
                : self::redactString((string) $value);
        }
        $event->setTags($tags);

        $exceptions = [];
        foreach ($event->getExceptions() as $exception) {
            $exceptions[] = self::sanitizeException($exception);
        }
        if ($exceptions !== []) {
            $event->setExceptions($exceptions);
        }

        $event->setBreadcrumb(array_map(
            static fn (Breadcrumb $breadcrumb): Breadcrumb => self::sanitizeBreadcrumb($breadcrumb),
            $event->getBreadcrumbs()
        ));

        $user = $event->getUser();
        if ($user instanceof UserDataBag) {
            $event->setUser(new UserDataBag(
                (string) ($user->getId() ?? '') ?: null,
                null,           // username
                null,           // email
                null,           // ip address
                $user->getSegment()
            ));
        }

        return $event;
    }

    public static function scrubBreadcrumb(Breadcrumb $breadcrumb): ?Breadcrumb
    {
        return self::sanitizeBreadcrumb($breadcrumb);
    }

    /**
     * Request context: pertahankan URL tanpa query string, method, dan status.
     * Body, cookie, dan header (Authorization/Cookie) dibuang total.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private static function sanitizeRequest(array $request): array
    {
        if ($request === []) {
            return [];
        }

        $url = (string) ($request['url'] ?? '');
        $clean = [
            'method' => $request['method'] ?? null,
            'url' => $url !== '' ? strtok($url, '?') : null,
            // Query string bisa memuat kata pencarian (nama pemilik, nomor
            // telepon, kode booking). Tidak dikirim.
            'query_string' => '',
            'data' => self::REDACTED,
            'cookies' => self::REDACTED,
            'headers' => [],
            'env' => $request['env'] ?? [],
        ];

        return array_filter($clean, static fn ($value) => $value !== null);
    }

    private static function sanitizeException(ExceptionDataBag $exception): ExceptionDataBag
    {
        // ExceptionDataBag dibangun dari Throwable (bukan string), sehingga objek
        // yang sudah ada dimutasi — bukan dibuat ulang dari nilai pesan.
        $exception->setValue(self::redactString($exception->getValue()));

        $stacktrace = $exception->getStacktrace();
        if ($stacktrace !== null) {
            foreach ($stacktrace->getFrames() as $frame) {
                $vars = $frame->getVars();
                if ($vars === []) {
                    continue;
                }
                // Variabel lokal bisa memuat $request, model pasien, token.
                $frame->setVars(self::scrubArray($vars));
            }
        }

        return $exception;
    }

    private static function sanitizeBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $metadata = [];
        foreach ($breadcrumb->getMetadata() as $key => $value) {
            if (self::isSensitiveKey((string) $key)) {
                $metadata[$key] = self::REDACTED;

                continue;
            }
            $metadata[$key] = is_array($value)
                ? self::scrubArray($value)
                : (is_scalar($value) ? self::redactString((string) $value) : $value);
        }

        return new Breadcrumb(
            $breadcrumb->getLevel(),
            $breadcrumb->getType(),
            $breadcrumb->getCategory(),
            $breadcrumb->getMessage() !== null ? self::redactString($breadcrumb->getMessage()) : null,
            $metadata,
            $breadcrumb->getTimestamp()
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function scrubArray(array $data, int $depth = 0): array
    {
        if ($depth > 6) {
            return [];
        }

        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $clean[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::scrubArray($value, $depth + 1);

                continue;
            }

            if (is_object($value)) {
                // Objek Eloquent/Collection bisa memuat seluruh atribut model.
                $clean[$key] = '[object]';

                continue;
            }

            $clean[$key] = is_string($value) ? self::redactString($value) : $value;
        }

        return $clean;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower($key)) ?? '';

        if ($normalized === '') {
            return false;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hapus pola rahasia yang sering muncul di pesan exception / SQL.
     */
    private static function redactString(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        $patterns = [
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i' => '$1[Filtered]',
            '/((?:password|passwd|token|secret|otp|cvv|cvc|server_key|client_key|api_key)\s*[=:]\s*)("[^"]*"|\'[^\']*\'|[^\s&,;]+)/i' => '$1[Filtered]',
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[email]',
            '/(?:\+62|62|0)8[0-9]{7,12}/' => '[phone]',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $result = preg_replace($pattern, $replacement, $value);
            if ($result !== null) {
                $value = $result;
            }
        }

        return $value;
    }
}
