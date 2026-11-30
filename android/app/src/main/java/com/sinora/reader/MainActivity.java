package com.sinora.reader;

import android.app.Activity;
import android.content.Intent;
import android.os.Build;
import android.os.Bundle;
import android.net.Uri;
import android.webkit.WebResourceRequest;
import android.view.KeyEvent;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.window.OnBackInvokedCallback;
import android.window.OnBackInvokedDispatcher;

import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;

/**
 * Hosts the Sinora PWA in a small native shell for Pixel testing.
 */
public class MainActivity extends Activity {
    private WebView webView;
    private OnBackInvokedCallback backCallback;
    private NativeArticleStore nativeArticleStore;

    /**
     * Create the WebView and open the configured Sinora URL.
     *
     * @param savedInstanceState Previous activity state, when available.
     */
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        webView = new WebView(this);
        nativeArticleStore = new NativeArticleStore(this);
        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        webView.addJavascriptInterface(nativeArticleStore, "SinoraNativeStore");
        webView.setWebViewClient(new WebViewClient() {
            /**
             * Keep external article pages outside the trusted Sinora WebView.
             *
             * @param view The WebView requesting navigation.
             * @param request The requested navigation.
             * @return Whether the navigation was handled by Android.
             */
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (request.isForMainFrame() && !isTrustedUrl(request.getUrl())) {
                    startActivity(new Intent(Intent.ACTION_VIEW, request.getUrl()));

                    return true;
                }

                return false;
            }
        });
        setContentView(webView);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            backCallback = this::handleBack;
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                OnBackInvokedDispatcher.PRIORITY_DEFAULT,
                backCallback
            );
        }

        webView.loadUrl(sharedUrl(getIntent()));
    }

    /**
     * Check whether a URL belongs to the configured Sinora origin.
     *
     * @param url The URL requested by the WebView.
     * @return True when the URL can access the native bridge.
     */
    private boolean isTrustedUrl(Uri url) {
        Uri trustedUrl = Uri.parse(BuildConfig.SINORA_URL);

        return trustedUrl.getScheme().equals(url.getScheme())
            && trustedUrl.getHost().equals(url.getHost())
            && trustedUrl.getPort() == url.getPort();
    }

    /**
     * Preserve normal browser-style back navigation inside the shell.
     */
    @Override
    public boolean onKeyDown(int keyCode, KeyEvent event) {
        if (keyCode == KeyEvent.KEYCODE_BACK) {
            handleBack();

            return true;
        }

        return super.onKeyDown(keyCode, event);
    }

    /**
     * Navigate within the WebView before allowing the activity to close.
     */
    private void handleBack() {
        if (webView.canGoBack()) {
            webView.goBack();
            return;
        }

        finish();
    }

    /**
     * Release the Android 13+ back callback with the activity.
     */
    @Override
    protected void onDestroy() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && backCallback != null) {
            getOnBackInvokedDispatcher().unregisterOnBackInvokedCallback(backCallback);
        }

        if (nativeArticleStore != null) {
            nativeArticleStore.close();
        }

        super.onDestroy();
    }

    /**
     * Turn an Android share intent into the PWA share-target URL.
     *
     * @param intent The activity intent.
     * @return The configured reader URL, optionally carrying the shared page.
     */
    private String sharedUrl(Intent intent) {
        if (!Intent.ACTION_SEND.equals(intent.getAction())) {
            return BuildConfig.SINORA_URL;
        }

        String sharedText = intent.getStringExtra(Intent.EXTRA_TEXT);
        if (sharedText == null || sharedText.isBlank()) {
            return BuildConfig.SINORA_URL;
        }

        String separator = BuildConfig.SINORA_URL.contains("?") ? "&" : "?";
        String title = intent.getStringExtra(Intent.EXTRA_TITLE);
        StringBuilder url = new StringBuilder(BuildConfig.SINORA_URL)
            .append(separator)
            .append("url=")
            .append(URLEncoder.encode(sharedText, StandardCharsets.UTF_8));
        if (title != null && !title.isBlank()) {
            url.append("&title=").append(URLEncoder.encode(title, StandardCharsets.UTF_8));
        }

        return url.toString();
    }
}
