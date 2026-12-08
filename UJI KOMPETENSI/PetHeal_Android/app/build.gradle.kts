import java.util.Properties
import java.io.FileInputStream

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("kotlin-kapt")
    id("com.google.dagger.hilt.android")
    id("com.google.gms.google-services")
    id("io.sentry.android.gradle")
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

    defaultConfig {
        applicationId = "com.christopheraldoo.petheal"
        minSdk = 24
        targetSdk = 34
        // Dinaikkan setiap kali APK/AAB dirilis ke pemasangan (Play/internal).
        versionCode = 2
        versionName = "1.1.0"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"

        // Midtrans Configuration (loaded from local.properties)
        buildConfigField("String", "MIDTRANS_CLIENT_KEY", "\"${localProperties.getProperty("MIDTRANS_CLIENT_KEY", "your-midtrans-client-key-here")}\"")
        buildConfigField("String", "MIDTRANS_MERCHANT_ID", "\"${localProperties.getProperty("MIDTRANS_MERCHANT_ID", "your-midtrans-merchant-id-here")}\"")
        buildConfigField("String", "MIDTRANS_BASE_URL", "\"https://api.sandbox.midtrans.com/v2/\"")
        buildConfigField("String", "MIDTRANS_SNAP_URL", "\"https://app.sandbox.midtrans.com/snap/v2/\"")
        
        // Backend URL
        buildConfigField("String", "BACKEND_BASE_URL", "\"${localProperties.getProperty("BACKEND_BASE_URL", "http://10.0.2.2:8000/api/")}\"")
        
        // Google OAuth Client ID
        buildConfigField("String", "GOOGLE_CLIENT_ID", "\"${localProperties.getProperty("GOOGLE_CLIENT_ID", "your-google-client-id-here")}\"")

        // Sentry — DSN publik (memang tertanam di APK). Diisi dari
        // local.properties agar repo tidak bergantung pada satu project.
        buildConfigField("String", "SENTRY_DSN", "\"${localProperties.getProperty("SENTRY_DSN", "")}\"")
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

            // APK/AAB rilis harus bertanda tangan. Tanpa keystore.properties
            // (mis. di mesin CI lain) build tetap jalan, tetapi berkas keluar
            // sebagai *-unsigned dan tidak bisa dipasang.
            signingConfig = if (keystorePropertiesFile.exists()) {
                signingConfigs.getByName("release")
            } else {
                null
            }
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

    // Midtrans SDK
    implementation("com.midtrans:uikit:2.0.0-SANDBOX") {
        // SDK Midtrans ikut membawa desugar_jdk_libs 1.1.5 sebagai dependency
        // biasa; begitu core library desugaring aktif, dex 'j$.' lama tercampur
        // dengan ext dex dan D8 menolak merge (mergeExtDexDebug gagal).
        // java.time tetap tersedia dari coreLibraryDesugaring 2.0.4 di atas.
        exclude(group = "com.android.tools", module = "desugar_jdk_libs")
        exclude(group = "com.android.tools", module = "desugar_jdk_libs_configuration")
    }

    // WebView for Snap Payment
    implementation("androidx.webkit:webkit:1.8.0")

    // Sentry — crash/ANR + APM untuk Android. DSN sama dengan backend &
    // frontend web (satu project "petheal") supaya dashboard System
    // Monitoring menampilkan error Android juga.
    implementation("io.sentry:sentry-android:8.67.0")

    // Testing
    testImplementation("junit:junit:4.13.2")
    androidTestImplementation("androidx.test.ext:junit:1.1.5")
    androidTestImplementation("androidx.test.espresso:espresso-core:3.5.1")
}

kapt {
    correctErrorTypes = true
}

// ProGuard mapping hanya diunggah bila token tersedia (env build/CI atau
// local.properties). Tanpa token, build tetap jalan dan mapping tidak diunggah.
sentry {
    autoInstallation {
        enabled.set(false)
    }
    org.set("petheal")
    projectName.set("petheal")

    val sentryToken = System.getenv("SENTRY_AUTH_TOKEN")
        ?: localProperties.getProperty("SENTRY_AUTH_TOKEN", "")

    authToken.set(sentryToken.ifBlank { null })
    autoUploadProguardMapping.set(sentryToken.isNotBlank())
    telemetry.set(false)
}
