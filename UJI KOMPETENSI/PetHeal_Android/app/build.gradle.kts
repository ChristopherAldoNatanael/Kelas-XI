import java.util.Properties
import java.io.FileInputStream

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("kotlin-kapt")
    id("com.google.dagger.hilt.android")
    id("com.google.gms.google-services")
}

// Load local.properties
val localProperties = Properties()
val localPropertiesFile = rootProject.file("local.properties")
if (localPropertiesFile.exists()) {
    localProperties.load(FileInputStream(localPropertiesFile))
}

// Kredensial tanda tangan rilis. File sengaja berada di luar Git
// (.gitignore) dan hanya dipakai bila ada — build debug tidak terpengaruh.
val keystoreProperties = Properties()
val keystorePropertiesFile = rootProject.file("keystore.properties")
if (keystorePropertiesFile.exists()) {
    keystoreProperties.load(FileInputStream(keystorePropertiesFile))
}

android {
    namespace = "com.christopheraldoo.petheal"
    compileSdk = 34

    testOptions {
        unitTests {
            // `android.util.Log` dan helper framework lain adalah stub di
            // android.jar yang melempar "not mocked". Kode produksi memang
            // memanggil Log, jadi unit test VM/repository akan gagal karena
            // baris log — bukan karena logika. Dengan ini stub mengembalikan
            // nilai default (null/0) sehingga perilaku bisnis yang diuji.
            isReturnDefaultValues = true
        }
    }

    defaultConfig {
        applicationId = "com.christopheraldoo.petheal"
        minSdk = 24
        targetSdk = 34
        // Dinaikkan setiap kali APK/AAB dirilis ke pemasangan (Play/internal).
        versionCode = 2
        versionName = "1.1.0"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"

        // Midtrans: aplikasi TIDAK memakai SDK, hanya membuka halaman Snap di
        // WebView. Host Snap bergantung pada build type (debug = sandbox,
        // release = produksi) — lihat blok buildTypes di bawah. Sebelumnya host
        // sandbox tertulis di defaultConfig sehingga build rilis pun membuka
        // halaman sandbox untuk pesanan nyata (audit SEC-04/FUN-10).
        buildConfigField("String", "MIDTRANS_SNAP_URL", "\"https://app.sandbox.midtrans.com/snap/v2/\"")
        
        // Backend URL
        buildConfigField("String", "BACKEND_BASE_URL", "\"${localProperties.getProperty("BACKEND_BASE_URL", "http://10.0.2.2:8000/api/")}\"")
        
        // Google OAuth Client ID
        buildConfigField("String", "GOOGLE_CLIENT_ID", "\"${localProperties.getProperty("GOOGLE_CLIENT_ID", "your-google-client-id-here")}\"")

        // Sentry — DSN publik (memang tertanam di APK). Diisi dari
        // local.properties agar repo tidak bergantung pada satu project.
        buildConfigField("String", "SENTRY_DSN", "\"${localProperties.getProperty("SENTRY_DSN", "")}\"")

        // Certificate pinning OPSIONAL (default kosong = tidak aktif).
        // Prosedur aktivasi & rotasi: data/remote/CertificatePins.kt dan
        // docs/engineering/SECURITY_GUIDELINES.md.
        buildConfigField(
            "String",
            "CERTIFICATE_PINS",
            "\"${localProperties.getProperty("CERTIFICATE_PINS", "")}\""
        )
        buildConfigField(
            "String",
            "CERTIFICATE_PIN_HOST",
            "\"${localProperties.getProperty("CERTIFICATE_PIN_HOST", "")}\""
        )

        // UUID ProGuard untuk mengaitkan stack trace rilis dengan berkas
        // mapping-nya. Plugin Gradle Sentry tidak dipakai (tidak kompatibel
        // dengan Gradle 8.9 — lihat KNOWN_ISSUES #8), jadi nilai ini diisi CI
        // (SENTRY_PROGUARD_UUID) dan diunggah dengan `sentry-cli upload-proguard
        // --uuid`. Di build lokal nilainya kosong dan SDK tidak memakainya.
        buildConfigField(
            "String",
            "SENTRY_PROGUARD_UUID",
            "\"${providers.environmentVariable("SENTRY_PROGUARD_UUID").orElse("").get()}\""
        )
    }

    signingConfigs {
        create("release") {
            if (keystorePropertiesFile.exists()) {
                // rootProject.file: path di keystore.properties relatif terhadap root repo.
                storeFile = rootProject.file(keystoreProperties.getProperty("RELEASE_STORE_FILE"))
                storePassword = keystoreProperties.getProperty("RELEASE_STORE_PASSWORD")
                keyAlias = keystoreProperties.getProperty("RELEASE_KEY_ALIAS")
                keyPassword = keystoreProperties.getProperty("RELEASE_KEY_PASSWORD")
            }
        }
    }

    buildTypes {
        debug {
            isMinifyEnabled = false
            // Enable logging in debug builds
            buildConfigField("boolean", "ENABLE_HTTP_LOGGING", "true")
        }
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
            // Disable logging in release builds
            buildConfigField("boolean", "ENABLE_HTTP_LOGGING", "false")

            // Pembayaran produksi: host Snap versi produksi. Nilai debug tetap
            // sandbox di defaultConfig, jadi tidak ada build yang bisa salah
            // lingkungan tanpa terlihat di build config.
            buildConfigField("String", "MIDTRANS_SNAP_URL", "\"https://app.midtrans.com/snap/v2/\"")

            // APK/AAB rilis harus bertanda tangan. Tanpa keystore.properties
            // (mis. di mesin CI lain) build tetap jalan, tetapi berkas keluar
            // sebagai *-unsigned dan tidak bisa dipasang.
            signingConfig = if (keystorePropertiesFile.exists()) {
                signingConfigs.getByName("release")
            } else {
                null
            }
        }

        // Varian khusus Macrobenchmark: build seperti rilis (R8, tanpa log)
        // tetapi ditandatangani kunci debug agar bisa dipasang di perangkat uji.
        // Tanpa varian ini, benchmark hanya mengukur build debug yang jauh
        // lebih lambat daripada yang dipakai pengguna.
        create("benchmark") {
            initWith(getByName("release"))
            signingConfig = signingConfigs.getByName("debug")
            matchingFallbacks += listOf("release")
            proguardFiles("proguard-rules.pro")
            buildConfigField("boolean", "ENABLE_HTTP_LOGGING", "false")
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // java.time dipakai di 13+ file (util/, ViewModel, Screen) padahal
        // minSdk 24. Tanpa desugaring, Android 7.x crash NoClassDefFoundError.
        isCoreLibraryDesugaringEnabled = true
    }

    kotlinOptions {
        jvmTarget = "17"
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }

    composeOptions {
        kotlinCompilerExtensionVersion = "1.5.10"
    }
}

// BackendIntegrationTest memanggil backend nyata. URL bisa diarahkan ke
// lingkungan lain (mis. ngrok) dengan: ./gradlew test -Dbackend.url=https://.../api/
tasks.withType<Test>().configureEach {
    systemProperty(
        "backend.url",
        System.getProperty("backend.url") ?: "http://127.0.0.1:8000/api/"
    )
}

dependencies {
    // Java time desugaring (minSdk 24) — versi kompatibel AGP 8.7
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.0.4")

    // Core Android
    implementation("androidx.core:core-ktx:1.12.0")
    // Baseline profile: memasang profil JIT bawaan library Compose/lifecycle saat
    // aplikasi pertama kali jalan, sehingga start pertama & scroll tidak perlu
    // "memanaskan" JIT sendiri (penyebab layar terasa patah-patah di build debug).
    implementation("androidx.profileinstaller:profileinstaller:1.3.1")
    implementation("androidx.appcompat:appcompat:1.6.1")
    implementation("androidx.biometric:biometric:1.1.0")
    implementation("com.google.android.material:material:1.10.0")
    implementation("androidx.activity:activity-compose:1.8.1")

    // Compose
    implementation(platform("androidx.compose:compose-bom:2023.10.01"))
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.ui:ui-graphics")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-extended")
    debugImplementation("androidx.compose.ui:ui-tooling")

    // Navigation
    implementation("androidx.navigation:navigation-compose:2.7.5")

    // Lifecycle
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.6.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.6.2")

    // Hilt
    implementation("com.google.dagger:hilt-android:2.48")
    kapt("com.google.dagger:hilt-android-compiler:2.48")
    implementation("androidx.hilt:hilt-navigation-compose:1.1.0")

    // Retrofit & OkHttp
    implementation("com.squareup.retrofit2:retrofit:2.9.0")
    implementation("com.squareup.retrofit2:converter-gson:2.9.0")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("com.squareup.okhttp3:logging-interceptor:4.12.0")

    // Coroutines
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3")

    // Coil
    implementation("io.coil-kt:coil-compose:2.5.0")

    // DataStore
    implementation("androidx.datastore:datastore-preferences:1.0.0")

    // Firebase - Updated to latest versions for better manifest handling
    implementation(platform("com.google.firebase:firebase-bom:33.8.0"))
    implementation("com.google.firebase:firebase-auth-ktx")
    implementation("com.google.firebase:firebase-messaging-ktx")
    implementation("com.google.android.gms:play-services-auth:21.0.0")

    // Catatan: SDK com.midtrans:uikit TIDAK dipakai (pembayaran memakai
    // WebView + Snap redirect URL dari backend). Dependency-nya dihapus agar
    // tidak menambah ukuran APK dan permukaan serangan tanpa fungsi.

    // WebView for Snap Payment
    implementation("androidx.webkit:webkit:1.8.0")

    // Sentry — crash/ANR + APM untuk Android. DSN sama dengan backend &
    // frontend web (satu project "petheal") supaya dashboard System
    // Monitoring menampilkan error Android juga.
    implementation("io.sentry:sentry-android:8.67.0")

    // ExifInterface androidx: android.media.ExifInterface punya bug keamanan
    // pada versi lama (lint [ExifInterface]) dan tidak konsisten soal orientasi.
    implementation("androidx.exifinterface:exifinterface:1.3.7")

    // Profileinstaller terbaru: versi 1.3.x menolak memasang baseline profile
    // di Android 15+ (SDK 35+) sehingga Macrobenchmark gagal dan pengguna baru
    // tidak mendapat AOT profile sama sekali.
    implementation("androidx.profileinstaller:profileinstaller:1.4.1")

    // Testing
    testImplementation("junit:junit:4.13.2")
    // org.json asli untuk unit test: android.jar menyediakan stub yang
    // melempar "not mocked", padahal serialisasi pengingat obat memakainya.
    testImplementation("org.json:json:20240303")
    // Dispatcher deterministik untuk menguji ViewModel (viewModelScope memakai
    // Dispatchers.Main yang tidak ada di JVM).
    testImplementation("org.jetbrains.kotlinx:kotlinx-coroutines-test:1.7.3")
    // MockK: repository adalah kelas final tanpa interface; MockK meniru kelas
    // final di JVM tanpa mengubah kode produksi (tanpa `open`).
    testImplementation("io.mockk:mockk:1.13.13")
    androidTestImplementation("androidx.test.ext:junit:1.1.5")
    androidTestImplementation("androidx.test.espresso:espresso-core:3.5.1")

    // Compose UI test: menguji composable sungguhan di perangkat tanpa Hilt
    // (composable stateless dipanggil langsung). Manifest debug menyediakan
    // ComponentActivity kosong yang dipakai createComposeRule().
    androidTestImplementation(platform("androidx.compose:compose-bom:2023.10.01"))
    androidTestImplementation("androidx.compose.ui:ui-test-junit4")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}

kapt {
    correctErrorTypes = true
}

