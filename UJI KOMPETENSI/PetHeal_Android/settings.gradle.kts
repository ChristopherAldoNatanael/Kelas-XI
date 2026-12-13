pluginManagement {
    repositories {
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories {
        google()
        mavenCentral()
    }
}

rootProject.name = "PetHeal"
include(":app")
// Modul benchmark terpisah: mengukur build mendekati rilis tanpa menambah
// dependensi benchmark ke APK produksi. Jalankan di perangkat/emulator:
//   ./gradlew :benchmark:connectedBenchmarkAndroidTest
include(":benchmark")
