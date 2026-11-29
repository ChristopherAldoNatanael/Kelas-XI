package com.christopheraldoo.petheal

import android.app.Application
import coil.ImageLoader
import coil.ImageLoaderFactory
import com.christopheraldoo.petheal.data.remote.SessionCacheBootstrap
import com.christopheraldoo.petheal.di.ApplicationScope
import com.christopheraldoo.petheal.service.AppVisibilityTracker
import com.christopheraldoo.petheal.service.NotificationChannels
import dagger.hilt.android.HiltAndroidApp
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
    }

    override fun newImageLoader(): ImageLoader = imageLoaderProvider.get()
}
