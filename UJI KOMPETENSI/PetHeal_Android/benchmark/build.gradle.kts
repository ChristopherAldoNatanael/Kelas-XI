plugins {
    id("com.android.test")
    id("org.jetbrains.kotlin.android")
}

/**
 * Modul Macrobenchmark.
 *
 * Mengukur varian `benchmark` aplikasi (R8 aktif, seperti rilis) — bukan build
 * debug. Modul terpisah supaya dependensi benchmark tidak masuk ke APK.
 *
 * Menjalankan:
 *   ./gradlew :benchmark:connectedBenchmarkAndroidTest
 *
 * Batasan yang disengaja: benchmark hanya menyentuh layar yang dapat dicapai
 * tanpa sesi login (cold start + layar Login). Alur beranda/booking/rekam medis
 * butuh akun dan backend nyata; mengukurnya dengan data palsu akan menghasilkan
 * angka yang tidak mewakili produksi.
 */
android {
    namespace = "com.christopheraldoo.petheal.benchmark"
    compileSdk = 34

    defaultConfig {
        minSdk = 24
        targetSdk = 34
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    kotlinOptions {
        jvmTarget = "17"
    }

    buildTypes {
        create("benchmark") {
            isDebuggable = true
            signingConfig = signingConfigs.getByName("debug")
            matchingFallbacks += listOf("release")
        }
    }

    targetProjectPath = ":app"
    // Benchmark berjalan di proses sendiri dan mengendalikan aplikasi target.
    experimentalProperties["android.experimental.self-instrumenting"] = true
}

dependencies {
    implementation("androidx.test.ext:junit:1.1.5")
    implementation("androidx.test.uiautomator:uiautomator:2.2.0")
    implementation("androidx.benchmark:benchmark-macro-junit4:1.2.3")
}
