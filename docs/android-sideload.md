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

The normal build is HTTPS-only. The Docker stack exposes Sinora through the
shared Traefik proxy on port 80, with a `localhost` host route for USB testing.
Start the stack, reverse the proxy port over USB, and build against the
phone-visible loopback hostname:

```sh
docker compose up -d
adb reverse tcp:80 tcp:80
cd android
./gradlew assembleDebug -PsinoraUrl=http://localhost
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

## Temporary public testing with ngrok

Use ngrok when the phone needs to reach Sinora away from the laptop's USB
connection. Keep MySQL, Redis, and all other Docker services private; expose
only the HTTP application route.

From the repository root, start Docker and create an HTTPS endpoint that
rewrites the incoming host to Sinora's local Traefik route:

```sh
docker compose up -d
ngrok http localhost:80 --host-header=rewrite
```

Copy the HTTPS URL printed by ngrok and build the Android shell with that URL:

```sh
cd android
./gradlew assembleDebug -PsinoraUrl=https://your-endpoint.ngrok.app
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

The tunnel is available only while the ngrok agent is running. The app still
uses its normal Sinora login, and downloaded articles continue to use the
native Room-backed offline store. After signing in, download a feed or tag,
enable airplane mode, and open Downloads to verify that the phone no longer
depends on the tunnel for stored articles.

Do not expose port 3306, Redis, phpMyAdmin, or Docker socket endpoints through
ngrok. Treat the tunnel URL as public and stop it when testing is complete.
