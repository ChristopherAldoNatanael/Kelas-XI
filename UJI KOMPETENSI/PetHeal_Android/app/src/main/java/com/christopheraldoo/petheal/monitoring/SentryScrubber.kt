package com.christopheraldoo.petheal.monitoring

import io.sentry.Breadcrumb
import io.sentry.SentryEvent

/**
 * Menghapus data pribadi & medis sebelum event dikirim ke Sentry.
 *
 * Kebijakan PetHeal: monitoring hanya untuk diagnostik teknis — tidak boleh
 * membawa email, nomor telepon, token, kartu pembayaran, maupun isi rekam
 * medis/SOAP. Backend sudah memakai SentrySanitizer; kelas ini adalah pasangan
 * untuk aplikasi Android.
 */
object SentryScrubber {

    private const val REDACTED = "[dihilangkan]"

    /** Kunci yang isinya tidak boleh keluar dari perangkat. */
    private val sensitiveKey = Regex(
        "(?i)(pass(word|wd)?|otp|token|authorization|cookie|secret|api[_-]?key|" +
            "card|pan|cvv|nik|email|phone|no_?hp|wa_|diagnos|medical|record|soap|chat|message_body)"
    )

    private val emailPattern = Regex("[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\.[A-Za-z]{2,}")
    private val phonePattern = Regex("(?<!\\d)(?:\\+62|62|0)8\\d{7,12}(?!\\d)")
    private val jwtPattern = Regex("eyJ[A-Za-z0-9_-]{8,}\\.[A-Za-z0-9_-]{8,}\\.[A-Za-z0-9_-]{5,}")
    private val bearerPattern = Regex("(?i)bearer\\s+[A-Za-z0-9._\\-+/=]{8,}")

    fun scrub(event: SentryEvent): SentryEvent? {
        // Identitas pengguna tidak diperlukan untuk memperbaiki crash.
        event.user = null

        event.request?.apply {
            data = null
            cookies = null
            queryString = null
            headers = null
        }

        event.message?.let { message ->
            message.formatted = redact(message.formatted)
        }

        event.exceptions?.forEach { exception ->
            exception.value = redact(exception.value)
        }

        event.extras?.let { extras ->
            extras.keys.toList().forEach { key ->
                val value = extras[key]
                extras[key] = if (sensitiveKey.containsMatchIn(key)) {
                    REDACTED
                } else {
                    redactValue(value)
                }
            }
        }

        event.breadcrumbs?.let { crumbs ->
            crumbs.removeAll { crumb -> scrubBreadcrumb(crumb) == null }
        }

        return event
    }

    /** Mengembalikan null bila breadcrumb seluruhnya sensitif (mis. console log token). */
    fun scrubBreadcrumb(breadcrumb: Breadcrumb): Breadcrumb? {
        breadcrumb.message = redact(breadcrumb.message)

        breadcrumb.data?.let { data ->
            data.keys.toList().forEach { key ->
                data[key] = if (sensitiveKey.containsMatchIn(key)) {
                    REDACTED
                } else {
                    redactValue(data[key])
                }
            }
        }

        return breadcrumb
    }

    private fun redactValue(value: Any?): Any? = when (value) {
        is String -> redact(value)
        else -> value
    }

    private fun redact(text: String?): String? {
        if (text.isNullOrBlank()) {
            return text
        }

        return text
            .replace(jwtPattern, "[token]")
            .replace(bearerPattern, "Bearer [token]")
            .replace(emailPattern, "[email]")
            .replace(phonePattern, "[telepon]")
    }
}
