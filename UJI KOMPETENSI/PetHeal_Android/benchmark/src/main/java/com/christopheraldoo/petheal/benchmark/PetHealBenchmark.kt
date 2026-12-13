package com.christopheraldoo.petheal.benchmark

import android.content.Intent
import androidx.benchmark.macro.CompilationMode
import androidx.benchmark.macro.FrameTimingMetric
import androidx.benchmark.macro.StartupMode
import androidx.benchmark.macro.StartupTimingMetric
import androidx.benchmark.macro.junit4.MacrobenchmarkRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.uiautomator.By
import androidx.test.uiautomator.UiDevice
import androidx.test.uiautomator.Until
import androidx.test.platform.app.InstrumentationRegistry
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

/**
 * Benchmark aplikasi PetHeal pada build mendekati rilis.
 *
 * Setiap `@Test` dijalankan beberapa iterasi oleh Macrobenchmark (default 5 +
 * 1 warmup). Angka yang dilaporkan adalah median frame duration / startup time.
 *
 * Yang diukur:
 *  - cold start (proses dibunuh tiap iterasi, kompilasi AOT penuh),
 *  - cold start tanpa kompilasi AOT (mendekati pengguna baru setelah install),
 *  - geser layar Login (satu-satunya layar yang bisa dibuka tanpa kredensial).
 *
 * Tidak diukur (butuh akun + backend nyata): beranda, daftar booking, daftar
 * hewan, rekam medis. Lihat docs/engineering/TESTING_GUIDE.md.
 */
@RunWith(AndroidJUnit4::class)
class PetHealBenchmark {

    @get:Rule
    val benchmarkRule = MacrobenchmarkRule()

    private val packageName = "com.christopheraldoo.petheal"

    @Test
    fun coldStartupCompilationBaselineProfile() = benchmarkRule.measureRepeated(
        packageName = packageName,
        metrics = listOf(StartupTimingMetric()),
        iterations = 3,
        startupMode = StartupMode.COLD,
        compilationMode = CompilationMode.Partial()
    ) {
        pressHome()
        startActivityAndWait()
    }

    @Test
    fun coldStartupUncompiled() = benchmarkRule.measureRepeated(
        packageName = packageName,
        metrics = listOf(StartupTimingMetric()),
        iterations = 3,
        startupMode = StartupMode.COLD,
        compilationMode = CompilationMode.None()
    ) {
        pressHome()
        startActivityAndWait()
    }

    @Test
    fun loginScreenScrolling() = benchmarkRule.measureRepeated(
        packageName = packageName,
        metrics = listOf(FrameTimingMetric()),
        iterations = 3,
        startupMode = StartupMode.WARM,
        compilationMode = CompilationMode.Partial()
    ) {
        pressHome()
        startActivityAndWait()

        val device = UiDevice.getInstance(InstrumentationRegistry.getInstrumentation())
        device.wait(Until.hasObject(By.pkg(packageName)), 5_000)

        // Gulir bolak-balik di layar Login: mengukur biaya komposisi ulang dan
        // rasterisasi tanpa bergantung pada data jaringan.
        repeat(3) {
            device.swipe(
                device.displayWidth / 2,
                (device.displayHeight * 0.75f).toInt(),
                device.displayWidth / 2,
                (device.displayHeight * 0.35f).toInt(),
                12
            )
            device.swipe(
                device.displayWidth / 2,
                (device.displayHeight * 0.35f).toInt(),
                device.displayWidth / 2,
                (device.displayHeight * 0.75f).toInt(),
                12
            )
        }
    }
}
