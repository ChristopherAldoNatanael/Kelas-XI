package com.christopheraldoo.petheal.util

/**
 * Aturan validasi yang SAMA dengan backend (audit A2, A5, A6).
 *
 * Kenapa diduplikasi di klien: server tetap satu-satunya penentu, tetapi
 * pengguna tidak perlu menunggu jaringan untuk tahu namanya mengandung angka
 * atau sandinya kurang panjang. Pesan di sini memakai kalimat yang sama agar
 * tidak membingungkan saat keduanya tampil.
 */
object SecurityInputs {

    const val MIN_PASSWORD_LENGTH = 8

    private val EMAIL_REGEX =
        Regex("^[A-Za-z0-9._%+\\-]+@[A-Za-z0-9.\\-]+\\.[A-Za-z]{2,24}$")

    /** Domain email sekali pakai yang ditolak server. */
    private val DISPOSABLE = setOf(
        "mailinator.com", "tempmail.com", "temp-mail.org", "guerrillamail.com",
        "10minutemail.com", "yopmail.com", "trashmail.com", "sharklasers.com",
        "getnada.com", "dispostable.com", "maildrop.cc", "throwawaymail.com"
    )

    private val COMMON_PASSWORDS = listOf(
        "password", "passw0rd", "qwerty", "123456", "1234567", "12345678",
        "123456789", "iloveyou", "admin", "letmein", "welcome", "petheal",
        "klinik", "dokter", "hewan", "kucing", "anjing", "rahasia", "sayang",
        "indonesia", "jakarta", "bismillah"
    )

    /** @return pesan kesalahan, atau null bila valid. */
    fun emailError(raw: String): String? {
        val email = raw.trim().lowercase()

        if (email.isEmpty()) return "Email wajib diisi."
        if (email.length > 254) return "Email terlalu panjang."
        if (email.contains("..")) return "Email tidak boleh mengandung titik ganda."
        if (!EMAIL_REGEX.matches(email)) return "Format email belum benar. Contoh: nama@email.com."

        val domain = email.substringAfter("@", "")
        if (domain in DISPOSABLE) return "Gunakan email aktif. Email sementara tidak diterima."

        return null
    }

    /** Nama orang: tanpa angka, tanpa simbol aneh (oodle A5). */
    fun nameError(raw: String): String? {
        val name = raw.trim().replace(Regex("\\s+"), " ")

        if (name.length < 2) return "Nama minimal 2 karakter."
        if (name.length > 60) return "Nama maksimal 60 karakter."
        if (name.any { it.isDigit() }) return "Nama tidak boleh mengandung angka."

        val allowed = name.all { ch ->
            ch.isLetter() || ch == ' ' || ch == '.' || ch == '\'' || ch == '-'
        }
        if (!allowed) return "Nama hanya boleh berisi huruf, spasi, titik, apostrof, atau tanda hubung."

        return null
    }

    /**
     * Satu syarat kebijakan sandi.
     *
     * `key` dipakai UI untuk memilih teks terjemahan (labels `reset_rule_*`),
     * `label` disimpan sebagai cadangan untuk pesan/log lama.
     */
    data class PasswordRule(
        val key: String,
        val label: String,
        val satisfied: Boolean
    )

    /** Daftar syarat untuk ditampilkan sebagai checklist hidup. */
    fun passwordRules(password: String): List<PasswordRule> = listOf(
        PasswordRule(
            key = "length",
            label = "Minimal $MIN_PASSWORD_LENGTH karakter",
            satisfied = password.length >= MIN_PASSWORD_LENGTH
        ),
        PasswordRule(
            key = "upper",
            label = "Ada huruf besar",
            satisfied = password.any { it.isUpperCase() }
        ),
        PasswordRule(
            key = "lower",
            label = "Ada huruf kecil",
            satisfied = password.any { it.isLowerCase() }
        ),
        PasswordRule(
            key = "digit",
            label = "Ada angka",
            satisfied = password.any { it.isDigit() }
        ),
        PasswordRule(
            key = "common",
            label = "Bukan kata sandi umum",
            satisfied = password.isNotBlank() && COMMON_PASSWORDS.none {
                password.lowercase().contains(it)
            }
        )
    )

    /** @return pesan kesalahan pertama, atau null bila memenuhi kebijakan. */
    fun passwordError(password: String): String? {
        if (password.isEmpty()) return "Kata sandi wajib diisi."
        if (password.length > 128) return "Kata sandi maksimal 128 karakter."

        val rules = passwordRules(password)
        val failed = rules.firstOrNull { !it.satisfied } ?: return null

        return when (failed.key) {
            "upper" -> "Kata sandi harus mengandung huruf besar."
            "lower" -> "Kata sandi harus mengandung huruf kecil."
            "digit" -> "Kata sandi harus mengandung angka."
            "common" -> "Kata sandi terlalu umum dan mudah ditebak."
            else -> failed.label
        }
    }

    fun isPasswordStrong(password: String): Boolean = passwordError(password) == null

    /** 0..1 untuk indikator kekuatan. */
    fun passwordStrength(password: String): Float {
        if (password.isEmpty()) return 0f
        val passed = passwordRules(password).count { it.satisfied }
        val lengthBonus = (password.length - MIN_PASSWORD_LENGTH).coerceIn(0, 6) / 30f
        return ((passed / 5f) * 0.85f + lengthBonus).coerceIn(0f, 1f)
    }

    /** Normalisasi email seperti server (trim + lowercase). */
    fun normalizeEmail(raw: String): String = raw.trim().lowercase()

    /** Normalisasi nama seperti server (rapatkan spasi). */
    fun normalizeName(raw: String): String = raw.trim().replace(Regex("\\s+"), " ")
}
