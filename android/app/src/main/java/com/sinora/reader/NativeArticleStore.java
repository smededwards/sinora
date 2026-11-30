package com.sinora.reader;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;
import android.webkit.JavascriptInterface;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * Stores downloaded article payloads in the native Android SQLite database.
 */
public class NativeArticleStore extends SQLiteOpenHelper {
    private static final String DATABASE_NAME = "sinora-reader.db";
    private static final int DATABASE_VERSION = 1;
    private static final String TABLE_ARTICLES = "downloaded_articles";

    /**
     * Create the native article store for the application context.
     *
     * @param context The Android application context.
     */
    public NativeArticleStore(Context context) {
        super(context.getApplicationContext(), DATABASE_NAME, null, DATABASE_VERSION);
    }

    /**
     * Create the downloaded article table.
     *
     * @param database The new SQLite database.
     */
    @Override
    public void onCreate(SQLiteDatabase database) {
        database.execSQL(
            "CREATE TABLE " + TABLE_ARTICLES + " (" +
                "offline_key TEXT PRIMARY KEY NOT NULL, " +
                "feed_id INTEGER NOT NULL, " +
                "guid TEXT NOT NULL, " +
                "article_json TEXT NOT NULL, " +
                "stored_at TEXT NOT NULL"
                + ")"
        );
    }

    /**
     * Apply native store schema upgrades.
     *
     * @param database The existing SQLite database.
     * @param oldVersion The previous schema version.
     * @param newVersion The requested schema version.
     */
    @Override
    public void onUpgrade(SQLiteDatabase database, int oldVersion, int newVersion) {
        // The first native schema has no released upgrade path yet.
    }

    /**
     * Store one downloaded article payload from the WebView.
     *
     * @param articleJson The JSON article payload to store.
     * @return True when the article was stored.
     * @throws JSONException When the payload is not a JSON object.
     */
    @JavascriptInterface
    public boolean saveArticle(String articleJson) throws JSONException {
        JSONObject article = new JSONObject(articleJson);
        String offlineKey = article.optString("offline_key");
        if (offlineKey.isBlank()) {
            throw new JSONException("Article is missing offline_key.");
        }

        ContentValues values = new ContentValues();
        values.put("offline_key", offlineKey);
        values.put("feed_id", article.optLong("feed_id"));
        values.put("guid", article.optString("guid"));
        values.put("article_json", article.toString());
        values.put("stored_at", article.optString("stored_at"));

        return getWritableDatabase().insertWithOnConflict(
            TABLE_ARTICLES,
            null,
            values,
            SQLiteDatabase.CONFLICT_REPLACE
        ) != -1;
    }

    /**
     * Return all stored article payloads in newest-first order.
     *
     * @return A JSON array containing stored article payloads.
     */
    @JavascriptInterface
    public String listArticles() {
        JSONArray articles = new JSONArray();
        try (Cursor cursor = getReadableDatabase().query(
            TABLE_ARTICLES,
            new String[]{"article_json"},
            null,
            null,
            null,
            null,
            "stored_at DESC"
        )) {
            while (cursor.moveToNext()) {
                try {
                    articles.put(new JSONObject(cursor.getString(0)));
                } catch (JSONException ignored) {
                    // Ignore a corrupt row so other offline articles remain readable.
                }
            }
        }

        return articles.toString();
    }

    /**
     * Remove one article from native offline storage.
     *
     * @param offlineKey The feed-scoped article key.
     * @return True when a stored row was removed.
     */
    @JavascriptInterface
    public boolean removeArticle(String offlineKey) {
        return getWritableDatabase().delete(
            TABLE_ARTICLES,
            "offline_key = ?",
            new String[]{offlineKey}
        ) > 0;
    }
}
