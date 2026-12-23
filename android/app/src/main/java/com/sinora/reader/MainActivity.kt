package com.sinora.reader

import android.app.Activity
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.KeyEvent
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.window.OnBackInvokedCallback
import android.window.OnBackInvokedDispatcher
import java.net.URLEncoder
import java.nio.charset.StandardCharsets

/**
 * Hosts the Sinora PWA in a small native shell for Pixel testing.
 */
class MainActivity : Activity() {
    private lateinit var webView: WebView
    private lateinit var nativeArticleStore: NativeArticleStore
    private var backCallback: OnBackInvokedCallback? = null

    /**
     * Create the WebView and open the configured Sinora URL.
     *
     * @param savedInstanceState Previous activity state, when available.
     */
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        webView = WebView(this)
        nativeArticleStore = NativeArticleStore(this)
        val settings: WebSettings = webView.settings
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        webView.addJavascriptInterface(nativeArticleStore, "SinoraNativeStore")
        webView.webViewClient = object : WebViewClient() {
            /**
             * Keep the native bridge limited to the trusted Sinora document.
             *
             * @param view The WebView beginning navigation.
             * @param url The URL beginning navigation.
             * @param favicon The page favicon, when available.
             */
            override fun onPageStarted(view: WebView, url: String, favicon: android.graphics.Bitmap?) {
                if (isTrustedUrl(Uri.parse(url))) {
                    view.addJavascriptInterface(nativeArticleStore, "SinoraNativeStore")
                } else {
                    view.removeJavascriptInterface("SinoraNativeStore")
                }
                super.onPageStarted(view, url, favicon)
            }

            /**
             * Keep external article pages outside the trusted Sinora WebView.
             *
             * @param view The WebView requesting navigation.
             * @param request The requested navigation.
             * @return Whether the navigation was handled by Android.
             */
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                if (request.isForMainFrame && !isTrustedUrl(request.url)) {
                    startActivity(Intent(Intent.ACTION_VIEW, request.url))
                    return true
                }

                return false
            }
        }
        setContentView(webView)

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val callback = OnBackInvokedCallback { handleBack() }
            backCallback = callback
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                OnBackInvokedDispatcher.PRIORITY_DEFAULT,
                callback,
            )
        }

        webView.loadUrl(sharedUrl(intent), mapOf("ngrok-skip-browser-warning" to "true"))
    }

    /**
     * Check whether a URL belongs to the configured Sinora origin.
     *
     * @param url The URL requested by the WebView.
     * @return True when the URL can access the native bridge.
     */
    private fun isTrustedUrl(url: Uri): Boolean {
        val trustedUrl = Uri.parse(BuildConfig.SINORA_URL)

        return trustedUrl.scheme == url.scheme
            && trustedUrl.host == url.host
            && trustedUrl.port == url.port
    }

    /**
     * Preserve normal browser-style back navigation inside the shell.
     */
    override fun onKeyDown(keyCode: Int, event: KeyEvent): Boolean {
        if (keyCode == KeyEvent.KEYCODE_BACK) {
            handleBack()
            return true
        }

        return super.onKeyDown(keyCode, event)
    }

    /**
     * Navigate within the WebView before allowing the activity to close.
     */
    private fun handleBack() {
        if (webView.canGoBack()) {
            webView.goBack()
            return
        }

        finish()
    }

    /**
     * Release native resources and the Android 13+ back callback.
     */
    override fun onDestroy() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            backCallback?.let { getOnBackInvokedDispatcher().unregisterOnBackInvokedCallback(it) }
        }
        nativeArticleStore.close()
        super.onDestroy()
    }

    /**
     * Turn an Android share intent into the PWA share-target URL.
     *
     * @param intent The activity intent.
     * @return The configured reader URL, optionally carrying the shared page.
     */
    private fun sharedUrl(intent: Intent): String {
        if (Intent.ACTION_SEND != intent.action) {
            return BuildConfig.SINORA_URL
        }

        val sharedText = intent.getStringExtra(Intent.EXTRA_TEXT)
        if (sharedText.isNullOrBlank()) {
            return BuildConfig.SINORA_URL
        }

        val separator = if (BuildConfig.SINORA_URL.contains("?")) "&" else "?"
        val title = intent.getStringExtra(Intent.EXTRA_TITLE)
        val url = StringBuilder(BuildConfig.SINORA_URL)
            .append(separator)
            .append("url=")
            .append(URLEncoder.encode(sharedText, StandardCharsets.UTF_8.name()))
        if (!title.isNullOrBlank()) {
            url.append("&title=").append(URLEncoder.encode(title, StandardCharsets.UTF_8.name()))
        }

        return url.toString()
    }
}
