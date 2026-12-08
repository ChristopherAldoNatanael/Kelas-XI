/**
 * Sentry untuk browser (konsol admin & portal dokter).
 *
 * Prinsip:
 * - SDK hanya dimuat bila DSN frontend dikonfigurasi (dynamic import).
 * - Tidak ada PII: email/nama user tidak dikirim. Hanya ID numerik & role.
 * - Body request/respons dan query string dibuang sebelum event dikirim.
 * - Source map TIDAK dipublikasikan; lihat docs/SENTRY_IMPLEMENTATION.md.
 */

const SENSITIVE_KEY_PATTERN =
    /(password|passwd|token|secret|otp|cvv|cvc|authorization|cookie|session|api[_-]?key|server[_-]?key|client[_-]?key|soap|diagnosis|medical[_-]?record|nik|ktp|card[_-]?number)/i;

function redact(value, depth = 0) {
    if (depth > 5) return '[Filtered]';
    if (Array.isArray(value)) return value.map((item) => redact(item, depth + 1));
    if (value && typeof value === 'object') {
        const clean = {};
        Object.keys(value).forEach((key) => {
            clean[key] = SENSITIVE_KEY_PATTERN.test(key) ? '[Filtered]' : redact(value[key], depth + 1);
        });
        return clean;
    }
    if (typeof value === 'string') {
        return value
            .replace(/(Bearer\s+)[A-Za-z0-9\-._~+/]+=*/gi, '$1[Filtered]')
            .replace(/((password|token|secret|otp)\s*[=:]\s*)("[^"]*"|'[^']*'|[^\s&,;]+)/gi, '$1[Filtered]')
            .replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, '[email]')
            .replace(/(?:\+62|62|0)8[0-9]{7,12}/g, '[phone]');
    }
    return value;
}

function scrubEvent(event) {
    if (event.request) {
        const url = String(event.request.url || '');
        event.request = {
            method: event.request.method,
            url: url.split('?')[0],
            query_string: '',
            data: '[Filtered]',
            cookies: '[Filtered]',
            headers: {},
        };
    }
    if (event.extra) event.extra = redact(event.extra);
    if (event.contexts) event.contexts = redact(event.contexts);
    if (event.breadcrumbs) {
        event.breadcrumbs = event.breadcrumbs.map((crumb) => ({
            ...crumb,
            data: crumb.data ? redact(crumb.data) : undefined,
            message: crumb.message ? redact(crumb.message) : undefined,
        }));
    }
    if (event.user) {
        event.user = { id: event.user.id, segment: event.user.segment };
    }
    return event;
}

export async function initSentryFrontend() {
    const configElement = document.getElementById('sentry-frontend-config');
    if (!configElement) return;

    let config;
    try {
        config = JSON.parse(configElement.textContent || '{}');
    } catch (error) {
        return;
    }

    if (!config || !config.dsn) return;

    let Sentry;
    try {
        Sentry = await import('@sentry/browser');
    } catch (error) {
        return;
    }

    const integrations = Sentry.getDefaultIntegrations({}).filter(
        // Body HTTP tidak pernah dikirim: data klinik & token bisa ada di sana.
        (integration) => integration.name !== 'HttpClient'
    );

    Sentry.init({
        dsn: config.dsn,
        environment: config.environment || 'production',
        release: config.release || undefined,
        tracesSampleRate: Number(config.traces_sample_rate ?? 0),
        sendDefaultPii: false,
        integrations,
        ignoreErrors: [
            'ResizeObserver loop limit exceeded',
            'ResizeObserver loop completed with undelivered notifications.',
            'Non-Error promise rejection captured',
        ],
        beforeSend: scrubEvent,
        beforeBreadcrumb(crumb) {
            if (crumb.data) crumb.data = redact(crumb.data);
            if (crumb.message) crumb.message = redact(crumb.message);
            if (crumb.category === 'fetch' || crumb.category === 'xhr') {
                const url = String(crumb.data?.url || '');
                if (url) crumb.data.url = url.split('?')[0];
            }
            return crumb;
        },
        initialScope: {
            tags: {
                surface: config.surface || 'admin-console',
                route: window.location.pathname,
                role: config.role || undefined,
            },
            user: config.user_id ? { id: String(config.user_id) } : undefined,
        },
    });
}

export function captureFrontendException(error) {
    // Dipakai modul lain yang menangkap error secara terprogram.
    import('@sentry/browser')
        .then((Sentry) => Sentry.captureException(error))
        .catch(() => {});
}
