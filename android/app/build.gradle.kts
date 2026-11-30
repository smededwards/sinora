plugins {
    id("com.android.application")
}

val sinoraUrl = providers.gradleProperty("sinoraUrl").orElse("https://app.sinora.local")

android {
    namespace = "com.sinora.reader"
    compileSdk = 35

    defaultConfig {
        applicationId = "com.sinora.reader"
        minSdk = 26
        targetSdk = 35
        versionCode = 1
        versionName = "0.1.0"
        buildConfigField("String", "SINORA_URL", "\"${sinoraUrl.get()}\"")
    }

    buildFeatures {
        buildConfig = true
    }
}
