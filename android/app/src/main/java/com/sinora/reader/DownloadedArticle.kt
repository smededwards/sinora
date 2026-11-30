package com.sinora.reader

import androidx.room3.ColumnInfo
import androidx.room3.Entity
import androidx.room3.PrimaryKey

/**
 * Stores the JSON payload used by the shared offline article adapter.
 */
@Entity(tableName = "downloaded_articles")
data class DownloadedArticle(
    @PrimaryKey
    @ColumnInfo(name = "offline_key")
    val offlineKey: String,
    @ColumnInfo(name = "feed_id")
    val feedId: Long,
    val guid: String,
    @ColumnInfo(name = "article_json")
    val articleJson: String,
    @ColumnInfo(name = "stored_at")
    val storedAt: String,
)
