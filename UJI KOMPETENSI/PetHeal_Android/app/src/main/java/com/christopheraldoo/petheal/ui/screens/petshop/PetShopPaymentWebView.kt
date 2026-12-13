package com.christopheraldoo.petheal.ui.screens.petshop

import android.annotation.SuppressLint
import android.util.Log
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.net.http.SslError
import android.os.Build
import android.webkit.SslErrorHandler
import android.webkit.WebSettings
import android.webkit.WebViewClient
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Sync
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.christopheraldoo.petheal.ui.screens.payment.PaymentWebViewPolicy
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.PetHealRadius
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.Surface
import androidx.compose.ui.res.stringResource
import com.christopheraldoo.petheal.R

private const val TAG = "PetShopPaymentWebView"

/**
 * Halaman pembayaran Midtrans IN-APP (WebView) untuk pesanan Pet Shop.
 *
 * Tidak pernah membuka browser luar: user membayar di dalam aplikasi, lalu
 * callback `[onCompleted]` dipakai aplikasi untuk memverifikasi status ke
 * server dan langsung kembali ke detail pesanan.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun PetShopPaymentWebView(
    url: String,
    isSyncing: Boolean,
    onCompleted: () -> Unit,
    onClose: () -> Unit
) {
    var hasLoadedUrl by remember { mutableStateOf(false) }
    var callbackHandled by remember { mutableStateOf(false) }

    fun handleCallback() {
        if (callbackHandled) return
        callbackHandled = true
        onCompleted()
    }

    // Pembayaran Midtrans: area WebView diangkat di atas gesture/nav bar
    // agar tombol bayar di bagian bawah halaman tidak tertutup sistem.
    Box(modifier = Modifier.fillMaxSize().navigationBarsPadding().background(Surface)) {
        AndroidView(
            factory = { context ->
                WebView(context).apply {
                    settings.javaScriptEnabled = true
                    settings.domStorageEnabled = true
                    settings.allowFileAccess = false
                    settings.allowContentAccess = false
                    settings.allowFileAccessFromFileURLs = false
                    settings.allowUniversalAccessFromFileURLs = false
                    settings.mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                        settings.safeBrowsingEnabled = true
                    }
                    settings.loadWithOverviewMode = true
                    settings.useWideViewPort = true
                    setPadding(0, 96, 0, 0)

                    webViewClient = object : WebViewClient() {
                        override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                            val target = request?.url?.toString() ?: return false

                            // Callback resmi aplikasi (petheal://) atau halaman
                            // finish Midtrans → selesaikan pembayaran di app.
                            // Status akhir TETAP dibaca dari server, bukan URL.
                            if (PaymentWebViewPolicy.isFinishUrl(target) ||
                                PaymentWebViewPolicy.isSettledUrl(target)
                            ) {
                                Log.d(TAG, "Payment callback intercepted: $target")
                                handleCallback()
                                return true
                            }

                            // Skema berbahaya (javascript:, file:, content:, …)
                            // tidak boleh dieksekusi di bingkai pembayaran.
                            if (PaymentWebViewPolicy.isBlockedScheme(target)) {
                                Log.w(TAG, "Blocked scheme in payment webview: ${target.take(80)}")
                                return true
                            }

                            return false
                        }

                        override fun onReceivedSslError(
                            view: WebView?,
                            handler: SslErrorHandler?,
                            error: SslError?
                        ) {
                            // Halaman pembayaran tidak pernah boleh lanjut dengan
                            // sertifikat yang tidak valid.
                            Log.e(TAG, "SSL error on payment page: ${error?.primaryError}")
                            handler?.cancel()
                        }

                        override fun onPageFinished(view: WebView?, url: String?) {
                            super.onPageFinished(view, url)
                            hasLoadedUrl = true

                            // Metode tanpa redirect /finish (VA, QRIS, e-wallet
                            // simulator) terdeteksi dari parameter status yang
                            // eksplisit, bukan dari kata "success" di URL.
                            if (!callbackHandled && (
                                    PaymentWebViewPolicy.isSettledUrl(url) ||
                                        PaymentWebViewPolicy.isFinishUrl(url)
                                    )
                            ) {
                                Log.d(TAG, "Completion page detected: $url")
                                handleCallback()
                            }
                        }

                        override fun onReceivedError(
                            view: WebView?,
                            request: WebResourceRequest?,
                            error: WebResourceError?
                        ) {
                            super.onReceivedError(view, request, error)

                            // Deeplink ke aplikasi e-wallet (gojek://, dana://)
                            // gagal di WebView → user bayar di luar, cek status
                            // saat kembali ke aplikasi.
                            val failing = request?.url?.toString().orEmpty()
                            if (!callbackHandled &&
                                request?.isForMainFrame == true &&
                                failing.isNotBlank() &&
                                !failing.startsWith("http://") &&
                                !failing.startsWith("https://")
                            ) {
                                Log.d(TAG, "External deeplink after payment: $failing")
                                handleCallback()
                            }
                        }
                    }
                }
            },
            modifier = Modifier.fillMaxSize()
        ) { webView ->
            if (!hasLoadedUrl && !callbackHandled) {
                webView.loadUrl(url)
            }
        }

        Surface(
            modifier = Modifier
                .fillMaxWidth()
                .align(Alignment.TopCenter),
            color = Surface,
            shadowElevation = 6.dp
        ) {
            Column(modifier = Modifier.fillMaxWidth()) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(horizontal = 8.dp)
                    .padding(top = 6.dp, bottom = 10.dp),
                horizontalArrangement = androidx.compose.foundation.layout.Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onClose) {
                    Icon(Icons.Filled.Close, contentDescription = "Tutup pembayaran", tint = OnBackground)
                }
                Text(
                    text = "Pembayaran",
                    fontSize = 16.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                // Aksi "cek status" diberi label supaya jelas fungsinya;
                // ikon saja membuat pembeli ragu menekannya.
                Surface(
                    onClick = { handleCallback() },
                    enabled = !isSyncing,
                    shape = RoundedCornerShape(PetHealRadius.pill),
                    color = PrimaryLight
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 11.dp, vertical = 7.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        if (isSyncing) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(13.dp),
                                color = Primary,
                                strokeWidth = 2.dp
                            )
                        } else {
                            Icon(
                                Icons.Filled.Sync,
                                contentDescription = null,
                                tint = Primary,
                                modifier = Modifier.size(14.dp)
                            )
                        }
                        Spacer(Modifier.width(5.dp))
                        Text(
                            text = if (isSyncing) stringResource(R.string.common_checking_status)
                                else stringResource(R.string.common_check_status),
                            fontSize = 11.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = Primary
                        )
                    }
                }
            }
            }
        }
    }
}

/**
 * Halaman apa pun yang menandakan alur bayar selesai ditangani oleh
 * [PaymentWebViewPolicy]; berkas ini tidak lagi punya heuristik sendiri.
 */
