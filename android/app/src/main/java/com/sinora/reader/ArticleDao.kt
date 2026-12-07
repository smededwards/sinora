package com.sinora.reader

import androidx.room3.Dao
import androidx.room3.Insert
import androidx.room3.OnConflictStrategy
import androidx.room3.Query

/**
 * Provides typed access to downloaded article rows.
 */
@Dao
interface ArticleDao {
    /**
     * Insert or replace one downloaded article.
     *
     * @param article The article row to store.
     */
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsert(article: DownloadedArticle)

    /**
     * Return stored JSON payloads in newest-first order.
     *
     * @return The stored article payloads.
     */
    @Query("SELECT article_json FROM downloaded_articles ORDER BY stored_at DESC")
    suspend fun listPayloads(): List<String>

    /**
     * Remove one feed-scoped article key.
     *
     * @param offlineKey The article key to remove.
     * @return The number of removed rows.
     */
    @Query("DELETE FROM downloaded_articles WHERE offline_key = :offlineKey")
    suspend fun remove(offlineKey: String): Int

    /**
     * Remove every locally downloaded article.
     *
     * @return The number of removed rows.
     */
    @Query("DELETE FROM downloaded_articles")
    suspend fun clear(): Int
}
