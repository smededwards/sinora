package com.sinora.reader;

import android.app.Activity;
import android.content.Intent;
import android.os.Build;
import android.os.Bundle;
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

    /**
     * Create the WebView and open the configured Sinora URL.
     *
     * @param savedInstanceState Previous activity state, when available.
     */
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        webView = new WebView(this);
        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        webView.setWebViewClient(new WebViewClient());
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
