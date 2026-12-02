# Android sideload build

Sinora includes a small HTTPS-only WebView shell for daily testing on the Pixel
6. The default build opens `https://app.sinora.local`; pass a different HTTPS
URL with `-PsinoraUrl` when testing another environment.

## Build the debug APK

From the repository root:

```sh
cd android
ANDROID_HOME=/usr/local/share/android-commandlinetools \
ANDROID_SDK_ROOT=/usr/local/share/android-commandlinetools \
./gradlew assembleDebug -PsinoraUrl=https://app.sinora.local
```

The APK is written to:

```text
android/app/build/outputs/apk/debug/app-debug.apk
```

## Install on a connected device

With USB debugging enabled and the Pixel 6 visible to `adb devices`:

```sh
adb install -r android/app/build/outputs/apk/debug/app-debug.apk
```

The shell forwards Android share-sheet URLs to Sinora and keeps normal WebView
navigation inside the app. When the shell is running, the shared offline store
adapter uses the native SQLite/Room database for downloaded articles; regular
browsers continue to use IndexedDB.

## USB local development

The normal build is HTTPS-only. For a local `php artisan serve` instance, the
debug manifest allows cleartext traffic only in the debug APK. Reverse the
development port over USB and build against the phone-visible loopback address:

```sh
adb reverse tcp:8000 tcp:8000
cd android
ANDROID_HOME=/usr/local/share/android-commandlinetools \
ANDROID_SDK_ROOT=/usr/local/share/android-commandlinetools \
./gradlew assembleDebug -PsinoraUrl=http://127.0.0.1:8000
adb install -r app/build/outputs/apk/debug/app-debug.apk
```
