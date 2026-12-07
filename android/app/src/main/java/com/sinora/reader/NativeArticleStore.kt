package com.sinora.reader

import android.content.Context
import android.webkit.JavascriptInterface
import androidx.room3.Room
import androidx.sqlite.driver.AndroidSQLiteDriver
import kotlinx.coroutines.runBlocking
import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject

/**
 * Bridges the shared offline article adapter to the Room database.
 */
class NativeArticleStore(context: Context) : AutoCloseable {
    private val database = Room.databaseBuilder<ArticleDatabase>(
        context.applicationContext,
        "sinora-reader.db",
    )
        .setDriver(AndroidSQLiteDriver())
        .build()
    private val articleDao = database.articleDao()

    /**
     * Store one downloaded article payload from the WebView.
     *
     * @param articleJson The JSON article payload to store.
     * @return True when the article was stored.
     * @throws JSONException When the payload is invalid or missing its key.
     */
    @JavascriptInterface
    fun saveArticle(articleJson: String): Boolean {
        val article = JSONObject(articleJson)
        val offlineKey = article.optString("offline_key")
        if (offlineKey.isBlank()) {
            throw JSONException("Article is missing offline_key.")
        }

        runBlocking {
            articleDao.upsert(
                DownloadedArticle(
                    offlineKey = offlineKey,
                    feedId = article.optLong("feed_id"),
                    guid = article.optString("guid"),
                    articleJson = article.toString(),
                    storedAt = article.optString("stored_at"),
                ),
            )
        }

        return true
    }

    /**
     * Return all stored article payloads in newest-first order.
     *
     * @return A JSON array containing stored article payloads.
     */
    @JavascriptInterface
    fun listArticles(): String {
        val articles = JSONArray()
        runBlocking {
            articleDao.listPayloads().forEach { payload ->
                try {
                    articles.put(JSONObject(payload))
                } catch (_: JSONException) {
                    // Ignore a corrupt row so other offline articles remain readable.
                }
            }
        }

        return articles.toString()
    }

    /**
     * Remove one article from native offline storage.
     *
     * @param offlineKey The feed-scoped article key.
     * @return True when a stored row was removed.
     */
    @JavascriptInterface
    fun removeArticle(offlineKey: String): Boolean = runBlocking {
        articleDao.remove(offlineKey) > 0
    }

    /**
     * Remove every article from the native offline store.
     *
     * @return The number of removed rows.
     */
    @JavascriptInterface
    fun clearArticles(): Int = runBlocking {
        articleDao.clear()
    }

    /**
     * Close the Room database when the shell activity is destroyed.
     */
    override fun close() {
        database.close()
    }
}
