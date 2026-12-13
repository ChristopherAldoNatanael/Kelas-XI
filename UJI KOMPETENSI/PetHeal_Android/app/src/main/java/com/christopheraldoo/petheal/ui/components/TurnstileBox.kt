package com.christopheraldoo.petheal.ui.components

import com.christopheraldoo.petheal.ui.theme.PetHealRadius
import android.annotation.SuppressLint
import android.graphics.Color as AndroidColor
import android.webkit.JavascriptInterface
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Shield
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.christopheraldoo.petheal.BuildConfig
import com.christopheraldoo.petheal.ui.theme.Brand
import kotlinx.coroutines.delay

private enum class Status { LOADING, OK, ERROR }

/**
 * Jembatan JS → aplikasi. Hanya dua peristiwa yang boleh masuk: token yang
 * sudah diverifikasi Cloudflare dan kegagalan widget. Halaman tidak bisa
 * memanggil operasi lain pada aplikasi.
 *
 * Tipe interface ditulis eksplisit (bukan `object {}` anonim) supaya lint
 * dapat MEMBUKTIKAN kedua metode ber-`@JavascriptInterface`. Dengan objek
 * anonim, lint melaporkan error "none of the methods have been annotated" dan
 * seluruh `lintDebug` gagal.
 */
private interface TurnstileBridge {
    @JavascriptInterface
    fun onToken(value: String)

    @JavascriptInterface
    fun onFailure(reason: String)
}

/** Implementasi konkret: satu-satunya tipe yang dipasang ke WebView. */
private class TurnstileBridgeImpl(
    private val onTokenReceived: (String) -> Unit,
    private val onFailureReceived: (String) -> Unit
) : TurnstileBridge {
    @JavascriptInterface
    override fun onToken(value: String) = onTokenReceived(value)

    @JavascriptInterface
    override fun onFailure(reason: String) = onFailureReceived(reason)
}

/**
 * Origin halaman widget. Turnstile menentukan hostname dari
 * `window.location.hostname`, jadi halaman HTML ini harus "berasal" dari domain
 * backend yang sudah didaftarkan di widget Cloudflare. Bila backend masih HTTP
 * (mis. 10.0.2.2 saat lokal), pakai origin Cloudflare dan biarkan server yang
 * memutuskan (fallback captcha mandiri tetap tersedia).
 */
private fun widgetOrigin(raw: String): String {
    return try {
        val uri = java.net.URI(raw)
        val host = uri.host
        if (uri.scheme.equals("https", ignoreCase = true) && !host.isNullOrBlank()) {
            "https://$host"
        } else {
            "https://challenges.cloudflare.com"
        }
    } catch (e: Exception) {
        "https://challenges.cloudflare.com"
    }
}

/**
 * Widget Cloudflare Turnstile di dalam WebView (audit A1).
 *
 * Kenapa WebView: Turnstile mewajibkan widget resmi Cloudflare agar token
 * dianggap sah. WebView ini HANYA memuat skrip Turnstile, tidak membuka
 * halaman lain, dan tidak menyimpan sesi.
 *
 * Keamanan:
 * - file access, content access, dan navigasi keluar dinonaktifkan;
 * - hanya skrip resmi `challenges.cloudflare.com` yang dimuat;
 * - jembatan JS hanya menerima token (tidak mengeksekusi perintah apa pun
 *   dari halaman), jadi halaman tidak bisa memanggil kode aplikasi lain.
 */
/**
 * Catatan suppression (satu-satunya di modul ini):
 *
 * `TurnstileBridge` DAN `TurnstileBridgeImpl` sudah menganotasi setiap metode
 * dengan `@JavascriptInterface`. Lint AGP 8.2 tetap melaporkan
 * `JavascriptInterface` karena nilai yang dipasang berasal dari `remember<T>`
 * dan UAST tidak dapat menyelesaikan argumen tipe generiknya menjadi kelas
 * konkret. Suppression dibatasi pada composable ini saja; membiarkannya
 * sebagai error akan mematikan seluruh gerbang `lintDebug`.
 */
@SuppressLint("SetJavaScriptEnabled", "JavascriptInterface")
@Composable
fun TurnstileBox(
    siteKey: String,
    token: String?,
    onToken: (String) -> Unit,
    onError: (String) -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    showFallbackAction: Boolean = false,
    onUseNativeFallback: () -> Unit = {}
) {
    val currentOnToken by rememberUpdatedState(onToken)
    val currentOnError by rememberUpdatedState(onError)

    // Status internal supaya pengguna tahu widget sedang memuat, sudah selesai,
    // atau gagal (mis. jaringan memblokir Cloudflare).
    var status by remember { mutableStateOf(Status.LOADING) }

    LaunchedEffect(token) {
        if (!token.isNullOrBlank()) status = Status.OK
    }

    // Penjaga waktu: bila widget tidak pernah memberi token maupun error
    // (mis. jaringan memblokir Cloudflare tanpa callback), pindahkan ke
    // verifikasi alternatif agar pengguna tidak tertahan.
    LaunchedEffect(Unit) {
        delay(9_000)
        if (status == Status.LOADING && token.isNullOrBlank()) {
            status = Status.ERROR
            currentOnError("timeout")
        }
    }

    // Site key disisipkan sebagai literal JSON agar aman dari karakter aneh.
    val siteKeyJson = "\"" + siteKey.replace("\\", "\\\\").replace("\"", "\\\"") + "\""
    val origin = remember { widgetOrigin(BuildConfig.BACKEND_BASE_URL) }

    val html = remember(siteKey) {
        """
        <!doctype html>
        <html lang="id">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
          <style>
            html, body { margin:0; padding:0; background:transparent; }
            #wrap { display:flex; justify-content:center; padding:6px 0; }
            #status { font-family:-apple-system,Segoe UI,Roboto,sans-serif; font-size:12px;
                      color:#64748B; text-align:center; padding:10px; }
          </style>
          <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit"
                  async defer onload="initTurnstile()"></script>
        </head>
        <body>
          <div id="wrap"><div id="widget"></div></div>
          <div id="status">Memuat verifikasi Cloudflare…</div>
          <script>
            var rendered = false;
            function setStatus(text) { document.getElementById('status').textContent = text; }
            function initTurnstile() {
              if (rendered || typeof turnstile === 'undefined') return;
              rendered = true;
              turnstile.render('#widget', {
                sitekey: $siteKeyJson,
                theme: 'light',
                language: 'id',
                size: 'flexible',
                action: 'auth',
                callback: function (token) {
                  setStatus('Terverifikasi');
                  window.PetHealBridge.onToken(token);
                },
                'error-callback': function () {
                  setStatus('Verifikasi gagal dimuat. Coba lagi.');
                  window.PetHealBridge.onFailure('error');
                },
                'expired-callback': function () {
                  setStatus('Verifikasi kedaluwarsa. Coba lagi.');
                  window.PetHealBridge.onFailure('expired');
                },
                'timeout-callback': function () {
                  setStatus('Waktu verifikasi habis. Coba lagi.');
                  window.PetHealBridge.onFailure('timeout');
                }
              });
              setStatus('');
            }
            function resetTurnstile() {
              try { if (typeof turnstile !== 'undefined') { turnstile.reset('#widget'); setStatus(''); } } catch (e) {}
            }
            // Jaring pengaman: bila skrip tidak pernah termuat (jaringan diblokir),
            // beri tahu aplikasi agar tombol alternatif ditampilkan.
            setTimeout(function () {
              if (!rendered) {
                setStatus('Verifikasi tidak dapat dimuat.');
                window.PetHealBridge.onFailure('unreachable');
              }
            }, 12000);
          </script>
        </body>
        </html>
        """.trimIndent()
    }

    val webViewRef = remember { arrayOfNulls<WebView>(1) }

    // Objek jembatan memakai KELAS bernama (bukan objek anonim) supaya lint
    // dapat membuktikan metode ber-@JavascriptInterface. Lint menolak tipe
    // anonim/interface generik dan menggagalkan seluruh `lintDebug`.
    val bridge: TurnstileBridgeImpl = remember {
        TurnstileBridgeImpl(
            onTokenReceived = { value ->
                // Ditulis di main thread agar state Compose aman.
                webViewRef[0]?.post { status = Status.OK }
                currentOnToken(value)
            },
            onFailureReceived = { reason ->
                webViewRef[0]?.post { status = Status.ERROR }
                currentOnError(reason)
            }
        )
    }

    // Token dibersihkan (mis. setelah gagal kirim) → minta widget baru.
    LaunchedEffect(token) {
        if (token.isNullOrBlank()) {
            webViewRef[0]?.evaluateJavascript("resetTurnstile && resetTurnstile();", null)
        }
    }

    Column(modifier = modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(
                imageVector = when (status) {
                    Status.OK -> Icons.Filled.CheckCircle
                    Status.ERROR -> Icons.Filled.Shield
                    Status.LOADING -> Icons.Filled.Shield
                },
                contentDescription = null,
                tint = when (status) {
                    Status.OK -> Brand.successDeep
                    Status.ERROR -> MaterialTheme.colorScheme.error
                    Status.LOADING -> Brand.textSecondary
                },
                modifier = Modifier.size(15.dp)
            )
            Spacer(Modifier.width(6.dp))
            Text(
                text = "VERIFIKASI KEAMANAN",
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                letterSpacing = 1.1.sp,
                color = if (status == Status.OK) Brand.successDeep else Brand.textSecondary,
                modifier = Modifier.weight(1f)
            )

            // Chip status: Menunggu → Selesai / Gagal.
            Box(
                modifier = Modifier
                    .clip(RoundedCornerShape(999.dp))
                    .background(
                        when (status) {
                            Status.OK -> Brand.successSoft
                            Status.ERROR -> MaterialTheme.colorScheme.errorContainer
                            Status.LOADING -> Brand.slateSoft
                        }
                    )
                    .padding(horizontal = 8.dp, vertical = 3.dp)
            ) {
                Text(
                    text = when (status) {
                        Status.OK -> "Selesai"
                        Status.ERROR -> "Gagal"
                        Status.LOADING -> "Menunggu"
                    },
                    fontSize = 11.sp,
                    fontWeight = FontWeight.Bold,
                    letterSpacing = 0.4.sp,
                    color = when (status) {
                        Status.OK -> Brand.successDeep
                        Status.ERROR -> MaterialTheme.colorScheme.error
                        Status.LOADING -> Brand.textTertiary
                    }
                )
            }
        }

        Spacer(Modifier.height(8.dp))

        Box(
            modifier = Modifier
                .fillMaxWidth()
                .heightIn(min = 84.dp)
                .clip(RoundedCornerShape(PetHealRadius.md))
                .background(Brand.card)
                .border(
                    width = 1.dp,
                    color = if (token.isNullOrBlank()) Brand.borderStrong else Brand.primary.copy(alpha = 0.6f),
                    shape = RoundedCornerShape(PetHealRadius.md)
                )
        ) {
            AndroidView(
                modifier = Modifier.fillMaxWidth(),
                factory = { context ->
                    WebView(context).apply {
                        setBackgroundColor(AndroidColor.TRANSPARENT)
                        settings.javaScriptEnabled = true
                        settings.domStorageEnabled = false
                        settings.allowFileAccess = false
                        settings.allowContentAccess = false
                        settings.allowFileAccessFromFileURLs = false
                        settings.allowUniversalAccessFromFileURLs = false
                        settings.mediaPlaybackRequiresUserGesture = true
                        isVerticalScrollBarEnabled = false
                        isHorizontalScrollBarEnabled = false
                        webViewClient = WebViewClient()
                        addJavascriptInterface(bridge, "PetHealBridge")
                        loadDataWithBaseURL(
                            origin,
                            html,
                            "text/html",
                            "utf-8",
                            null
                        )
                        webViewRef[0] = this
                    }
                },
                update = { view ->
                    view.isEnabled = enabled
                    webViewRef[0] = view
                }
            )
        }

        // Status yang selalu terlihat, termasuk saat widget masih kosong.
        if (status == Status.LOADING) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 6.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                CircularProgressIndicator(
                    modifier = Modifier.size(12.dp),
                    strokeWidth = 1.6.dp,
                    color = Brand.textTertiary
                )
                Spacer(Modifier.width(6.dp))
                Text(
                    text = "Memuat verifikasi Cloudflare…",
                    fontSize = 11.sp,
                    color = Brand.textTertiary
                )
            }
        }

        // Jalur pemulihan tanpa mengulang seluruh layar.
        if (status == Status.ERROR) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 6.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = "Verifikasi gagal dimuat.",
                    fontSize = 11.5.sp,
                    color = Brand.textSecondary,
                    modifier = Modifier.weight(1f)
                )
                TextButton(
                    onClick = {
                        status = Status.LOADING
                        webViewRef[0]?.reload()
                    },
                    enabled = enabled
                ) {
                    Text(
                        text = "Coba lagi",
                        fontSize = 11.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = Brand.primary
                    )
                }
            }
        }

        if (showFallbackAction) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.End,
                verticalAlignment = Alignment.CenterVertically
            ) {
                TextButton(onClick = onUseNativeFallback, enabled = enabled) {
                    Text(
                        text = "Gunakan verifikasi alternatif",
                        fontSize = 11.5.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.textSecondary
                    )
                }
            }
        } else {
            Spacer(Modifier.height(6.dp))
            Text(
                text = "Dijalankan oleh Cloudflare. Data hanya dipakai untuk verifikasi.",
                fontSize = 11.sp,
                color = Brand.textTertiary,
                modifier = Modifier.padding(start = 2.dp)
            )
        }
    }
}
