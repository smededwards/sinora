import org.jetbrains.kotlin.gradle.dsl.JvmTarget

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("com.google.devtools.ksp")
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

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

kotlin {
    compilerOptions {
        jvmTarget.set(JvmTarget.JVM_17)
    }
}

ksp {
    arg("room.schemaLocation", "$projectDir/schemas")
}

dependencies {
    val roomVersion = "3.0.3"
    val sqliteVersion = "2.7.1"

    implementation("androidx.room3:room3-runtime:$roomVersion")
    implementation("androidx.sqlite:sqlite-framework:$sqliteVersion")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.10.2")
    ksp("androidx.room3:room3-compiler:$roomVersion")
}
