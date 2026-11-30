package com.sinora.reader

import androidx.room3.Database
import androidx.room3.RoomDatabase

/**
 * Room database containing the native offline article cache.
 */
@Database(entities = [DownloadedArticle::class], version = 1, exportSchema = true)
abstract class ArticleDatabase : RoomDatabase() {
    /**
     * Return the DAO used by the native WebView bridge.
     *
     * @return The downloaded article DAO.
     */
    abstract fun articleDao(): ArticleDao
}
