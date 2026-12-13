# Add project specific ProGuard rules here.
# You can control the set of applied configuration files using the
# proguardFiles setting in build.gradle.
#
# For more details, see
#   http://developer.android.com/guide/developing/tools/proguard.html

# If your project uses WebView with JS, uncomment the following
# and specify the fully qualified class name to the JavaScript interface
# class:
#-keepclassmembers class fqcn.of.javascript.interface.for.webview {
#   public *;
#}

# Uncomment this to preserve the line number information for
# debugging stack traces.
#-keepattributes SourceFile,LineNumberTable

# If you keep the line number information, uncomment this to
# hide the original source file name.
#-renamesourcefileattribute SourceFile

# ============= MIDTRANS SDK =============
# Keep Midtrans classes
-keep class com.midtrans.** { *; }
-dontwarn com.midtrans.**

# Keep Gson serialization
-keepattributes Signature
-keepattributes *Annotation*
-keepattributes EnclosingMethod
-keepattributes InnerClasses

# Keep model classes for Gson
-keep class com.christopheraldoo.petheal.data.model.** { *; }

# Gson specific rules
-keep class sun.misc.Unsafe { *; }
-keep class com.google.gson.stream.** { *; }
-keep class com.google.gson.** { *; }

# Retrofit
-keepattributes RuntimeVisibleAnnotations
-keep class retrofit2.** { *; }
-keepclasseswithmembers class * {
    @retrofit2.http.* <methods>;
}

# OkHttp
-dontwarn okhttp3.**
-dontwarn okio.**
-keepnames class okhttp3.internal.publicsuffix.PublicSuffixDatabase

# WebView JavaScript Interface (for Midtrans Snap)
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}

# Keep JavaScript interface classes for payment WebView
-keepclassmembers class com.christopheraldoo.petheal.ui.screens.payment.** {
    *;
}
# ── Sentry 8.67 vs compileSdk 34 ────────────────────────────────────────────
# SDK Sentry menyebut kelas platform API 35 (ApplicationStartInfo,
# ProfilingManager, ProfilingResult) yang belum ada di compileSdk 34. Sentry
# memakainya hanya pada perangkat API 35+ dengan penjagaan versi, jadi aman
# diabaikan saat minifikasi. Tanpa aturan ini `assembleRelease` gagal di R8
# (audit 2026-12-13). Bila compileSdk dinaikkan ke 35, aturan ini bisa dihapus.
-dontwarn android.app.ApplicationStartInfo
-dontwarn android.os.ProfilingManager
-dontwarn android.os.ProfilingResult
