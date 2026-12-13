package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.local.PhotoVersionStore
import android.app.Application
import coil.ImageLoader
import coil.ImageLoaderFactory
import com.christopheraldoo.petheal.data.remote.SessionCacheBootstrap
import com.christopheraldoo.petheal.di.ApplicationScope
import com.christopheraldoo.petheal.monitoring.SentryScrubber
import com.christopheraldoo.petheal.service.AppVisibilityTracker
import com.christopheraldoo.petheal.service.NotificationChannels
import dagger.hilt.android.HiltAndroidApp
import io.sentry.SentryOptions
import io.sentry.android.core.SentryAndroid
import javax.inject.Inject
import javax.inject.Provider
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@HiltAndroidApp
class PetHealApplication : Application(), ImageLoaderFactory {

    // Jangan membuat ImageLoader (cache disk/memori) saat Application dibuat.
    // Coil memintanya lewat Provider pada gambar pertama, setelah layar tampil.
    @Inject
    lateinit var imageLoaderProvider: Provider<ImageLoader>

    /**
     * Mengisi cache token/tenant di memori sebelum layar pertama memanggil API,
     * sehingga [com.christopheraldoo.petheal.data.remote.NetworkInterceptor]
     * tidak perlu membaca DataStore dengan `runBlocking` per permintaan.
     */
    @Inject
    lateinit var sessionCacheBootstrap: SessionCacheBootstrap

    @Inject
    @ApplicationScope
    lateinit var appScope: CoroutineScope

    override fun onCreate() {
        super.onCreate()
        // Dipasang paling awal supaya crash saat start tetap tertangkap.
        initSentry()
        // Kanal notifikasi dibuat di background: pembuatan channel memakai
        // binder sistem dan tidak boleh menahan frame pertama. FCM service
        // juga memanggil ensureCreated sendiri bila push datang lebih dulu.
        appScope.launch {
            delay(400)
            NotificationChannels.ensureCreated(this@PetHealApplication)
        }
        // Menentukan TTS (foreground) vs notifikasi channel (background).
        AppVisibilityTracker.register(this)
        // Cache sesi: token + slug klinik untuk header permintaan.
        sessionCacheBootstrap.start()
        // Versi foto per path: dipakai buildPhotoUrl sebagai cache-buster
        // setelah pengguna mengganti foto (KNOWN_ISSUES #4).
        PhotoVersionStore.init(this)
    }

    override fun newImageLoader(): ImageLoader = imageLoaderProvider.get()

    /**
     * Satu project Sentry yang sama dengan backend & web (org/project "petheal"),
     * sehingga error Android muncul di dashboard System Monitoring tanpa
     * konfigurasi tambahan. DSN kosong = SDK nonaktif (build tanpa monitoring).
     */
    private fun initSentry() {
        val dsn = BuildConfig.SENTRY_DSN.trim()

        // Tanpa DSN, SDK sengaja tidak diaktifkan (Sentry.init menolak DSN null).
        if (dsn.isEmpty()) {
            return
        }

        SentryAndroid.init(this) { options ->
            options.dsn = dsn
            options.environment = if (BuildConfig.DEBUG) "development" else "production"
            options.release = "petheal-android@${BuildConfig.VERSION_NAME}+${BuildConfig.VERSION_CODE}"
            options.tracesSampleRate = if (BuildConfig.DEBUG) 1.0 else 0.1
            options.isSendDefaultPii = false
            options.isEnableAutoSessionTracking = true
            options.isAnrEnabled = true
            // Kaitkan build ini dengan mapping ProGuard yang diunggah CI.
            // Tanpa uuid, Sentry tidak bisa men-deobfuscate stack trace rilis.
            BuildConfig.SENTRY_PROGUARD_UUID.trim().takeIf { it.isNotEmpty() }?.let { uuid ->
                options.proguardUuid = uuid
            }
            options.beforeSend = SentryOptions.BeforeSendCallback { event, _ ->
                SentryScrubber.scrub(event)
            }
            options.beforeBreadcrumb = SentryOptions.BeforeBreadcrumbCallback { breadcrumb, _ ->
                SentryScrubber.scrubBreadcrumb(breadcrumb)
            }
        }
    }
}
