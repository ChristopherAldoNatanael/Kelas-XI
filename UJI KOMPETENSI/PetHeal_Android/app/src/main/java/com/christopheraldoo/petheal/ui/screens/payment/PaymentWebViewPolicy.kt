package com.christopheraldoo.petheal.ui.screens.payment

/**
 * Aturan URL untuk semua halaman pembayaran di dalam aplikasi.
 *
 * **Kenapa dipisah dari Composable (audit SEC-06).** Sebelumnya setiap
 * WebView pembayaran memakai heuristik `lower.contains("success")` /
 * `contains("berhasil")` untuk menyimpulkan bahwa pembayaran selesai. Setiap
 * URL yang kebetulan memuat kata itu — termasuk halaman instruksi, halaman
 * bank, atau halaman pihak ketiga — dianggap "selesai", lalu aplikasi memicu
 * sinkronisasi dan dialog hasil. Selain itu `shouldOverrideUrlLoading`
 * mengembalikan `false` untuk SEMUA alamat http(s), sehingga WebView pembayaran
 * dapat dibelokkan ke host mana pun di dalam bingkai aplikasi (permukaan
 * phishing).
 *
 * Objek ini murni (tanpa Android API) sehingga bisa diuji unit test.
 *
 * Prinsip yang dipakai:
 * 1. Status pembayaran TIDAK PERNAH ditentukan dari URL. Tanda "selesai" di
 *    sini hanya memicu pemeriksaan status ke backend.
 * 2. Tanda selesai hanya dikenali dari parameter query yang eksplisit
 *    (`transaction_status=settlement|capture`) atau halaman `/finish` resmi
 *    Midtrans — bukan dari kata di dalam path.
 * 3. Skema berbahaya (`javascript:`, `file:`, `content:`, `intent:` selain
 *    dompet digital) diblokir total.
 */
object PaymentWebViewPolicy {

    /** Host Midtrans yang sah (produksi + sandbox + partner). */
    private val MIDTRANS_HOSTS = listOf(
        "midtrans.com",
        "midtrans.co.id",
        "veritrans.co.id"
    )

    /** Skema deeplink aplikasi dompet digital yang lazim dipakai Snap. */
    private val WALLET_SCHEMES = setOf(
        "gojek", "gopay", "dana", "ovo", "shopeepay", "linkaja", "bri", "bca", "mandiri"
    )

    private val SETTLED_STATUS = setOf("settlement", "capture")

    /** True bila URL boleh dimuat di WebView pembayaran. */
    fun isTrustedNavigation(url: String?): Boolean {
        val value = url?.trim().orEmpty()
        if (value.isEmpty()) return false
        if (value.startsWith("petheal://")) return true
        val parsed = parse(value) ?: return false
        if (parsed.scheme != "https") return false
        return MIDTRANS_HOSTS.any { host -> parsed.host == host || parsed.host.endsWith(".$host") }
    }

    /**
     * True bila skema harus diblokir di dalam WebView (bukan http/https,
     * bukan skema aplikasi, bukan deeplink dompet yang sah).
     */
    fun isBlockedScheme(url: String?): Boolean {
        val value = url?.trim().orEmpty()
        if (value.isEmpty()) return false
        if (value.startsWith("petheal://")) return false
        val scheme = value.substringBefore(':', "").lowercase()
        if (scheme.isEmpty()) return false
        return when (scheme) {
            "http", "https" -> false
            "javascript", "file", "content", "data", "blob", "intent", "android-app" -> true
            else -> scheme !in WALLET_SCHEMES
        }
    }

    /** Halaman akhir resmi Midtrans (redirect setelah pembayaran). */
    fun isFinishUrl(url: String?): Boolean {
        val value = url?.trim().orEmpty()
        if (value.isEmpty()) return false
        if (value.startsWith("petheal://")) return true
        val parsed = parse(value) ?: return false
        if (parsed.host.isEmpty()) return false
        val isMidtransHost = MIDTRANS_HOSTS.any { parsed.host == it || parsed.host.endsWith(".$it") }
        if (!isMidtransHost) return false
        return parsed.path.lowercase().contains("/finish")
    }

    /**
     * True bila URL memuat status transaksi yang SUDAH final dan berhasil.
     * Hanya parameter query yang dihitung; kata "success" di path diabaikan.
     */
    fun isSettledUrl(url: String?): Boolean {
        val value = url?.trim().orEmpty()
        if (value.isEmpty()) return false
        val status = queryParameter(value, "transaction_status")?.lowercase() ?: return false
        return status in SETTLED_STATUS
    }

    /** Status dari parameter query, bila ada (untuk diteruskan ke backend). */
    fun transactionStatus(url: String?): String? = queryParameter(url.orEmpty(), "transaction_status")

    /** order_id dari parameter query, bila ada. */
    fun orderId(url: String?): String? =
        queryParameter(url.orEmpty(), "order_id") ?: queryParameter(url.orEmpty(), "orderId")

    /** payment_type dari parameter query, bila ada. */
    fun paymentType(url: String?): String? = queryParameter(url.orEmpty(), "payment_type")

    // ── parsing minimal tanpa android.net.Uri (agar bisa diuji di JVM) ──────

    private data class Parsed(val scheme: String, val host: String, val path: String, val query: String)

    private fun parse(url: String): Parsed? {
        val scheme = url.substringBefore("://", "").lowercase()
        if (scheme.isEmpty()) return null
        val rest = url.substringAfter("://", "")
        val authorityAndPath = rest.substringBefore('#')
        val authority = authorityAndPath.substringBefore('/').substringAfter('@')
        val pathAndQuery = authorityAndPath.substringAfter('/', "")
        val path = "/" + pathAndQuery.substringBefore('?')
        val query = pathAndQuery.substringAfter('?', "")
        val host = authority.substringBefore(':').lowercase()
        return Parsed(scheme = scheme, host = host, path = path, query = query)
    }

    private fun queryParameter(url: String, key: String): String? {
        val query = url.substringAfter('?', "").substringBefore('#')
        if (query.isEmpty()) return null
        return query.split('&')
            .mapNotNull { part ->
                val name = part.substringBefore('=', "").trim()
                if (!name.equals(key, ignoreCase = true)) null
                else part.substringAfter('=', "").let { raw ->
                    runCatching { java.net.URLDecoder.decode(raw, "UTF-8") }.getOrDefault(raw)
                }
            }
            .firstOrNull()
    }
}
