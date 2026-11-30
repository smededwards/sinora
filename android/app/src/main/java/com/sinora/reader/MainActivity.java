package com.sinora.reader;

import android.app.Activity;
import android.content.Intent;
import android.os.Bundle;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;

import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;

/**
 * Hosts the Sinora PWA in a small native shell for Pixel testing.
 */
public class MainActivity extends Activity {
    private WebView webView;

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
        settings.setDatabaseEnabled(true);
        webView.setWebViewClient(new WebViewClient());
        setContentView(webView);

        webView.loadUrl(sharedUrl(getIntent()));
    }

    /**
     * Preserve normal browser-style back navigation inside the shell.
     */
    @Override
    public void onBackPressed() {
        if (webView.canGoBack()) {
            webView.goBack();
            return;
        }

        super.onBackPressed();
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
