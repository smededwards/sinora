<script setup>
import { onMounted, ref } from 'vue';

const tokenKey = 'sinora_token';
const token = ref(localStorage.getItem(tokenKey));
const email = ref('sinora@example.test');
const password = ref('password');
const captureUrl = ref('');
const loginError = ref('');
const actionMessage = ref('');
const feeds = ref([]);
const articles = ref([]);
const loading = ref(true);
const refreshing = ref(false);

async function request(path, options = {}) {
    const response = await fetch(`/api${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            ...(token.value ? { Authorization: `Bearer ${token.value}` } : {}),
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...options.headers,
        },
    });

    if (response.status === 401) {
        signOut();
        throw new Error('Please sign in again.');
    }

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error(data.message || 'Something went wrong.');
    }

    return response.json();
}

async function signIn() {
    loginError.value = '';

    try {
        const data = await request('/login', {
            method: 'POST',
            body: JSON.stringify({ email: email.value, password: password.value }),
        });

        token.value = data.token;
        localStorage.setItem(tokenKey, data.token);
        await loadReader();
    } catch (error) {
        loginError.value = error.message;
    }
}

function signOut() {
    token.value = null;
    localStorage.removeItem(tokenKey);
    feeds.value = [];
    articles.value = [];
}

async function loadReader() {
    if (!token.value) {
        loading.value = false;
        return;
    }

    loading.value = true;
    try {
        const [feedData, articleData] = await Promise.all([
            request('/feeds'),
            request('/articles'),
        ]);
        feeds.value = feedData;
        articles.value = articleData;
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        loading.value = false;
    }
}

async function refresh() {
    refreshing.value = true;
    actionMessage.value = 'Refreshing feeds…';
    try {
        await request('/refresh', { method: 'POST' });
        await loadReader();
        actionMessage.value = 'Feeds refreshed.';
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        refreshing.value = false;
    }
}

async function updateState(article, state) {
    try {
        await request(`/articles/${article.id}/state`, {
            method: 'PATCH',
            body: JSON.stringify(state),
        });
        Object.assign(article, state);
    } catch (error) {
        actionMessage.value = error.message;
    }
}

async function download(article) {
    try {
        const data = await request(`/articles/${article.id}/download`, { method: 'POST' });
        article.downloaded_at = data.downloaded_at;
        actionMessage.value = 'Article marked for offline reading.';
    } catch (error) {
        actionMessage.value = error.message;
    }
}

async function capture() {
    if (!captureUrl.value) {
        return;
    }

    try {
        await request('/captures', {
            method: 'POST',
            body: JSON.stringify({ url: captureUrl.value }),
        });
        captureUrl.value = '';
        actionMessage.value = 'Saved to Sinora.';
    } catch (error) {
        actionMessage.value = error.message;
    }
}

onMounted(loadReader);
</script>

<template>
    <main v-if="!token" class="auth-shell">
        <section class="auth-card" aria-labelledby="sign-in-heading">
            <p class="eyebrow">Personal reading space</p>
            <h1 id="sign-in-heading">Sinora</h1>
            <p class="muted">Sign in to keep your reading queue private and in sync.</p>
            <form @submit.prevent="signIn">
                <label for="email">Email</label>
                <input id="email" v-model="email" type="email" autocomplete="email" required>
                <label for="password">Password</label>
                <input id="password" v-model="password" type="password" autocomplete="current-password" required>
                <p v-if="loginError" class="error" role="alert">{{ loginError }}</p>
                <button class="primary-button" type="submit">Sign in</button>
            </form>
        </section>
    </main>
    <main v-else class="sinora-shell">
        <aside class="sidebar">
            <p class="eyebrow">Personal reader</p>
            <h1>Sinora</h1>
            <nav aria-label="Sinora sections">
                <a class="nav-link active" href="#latest">Latest <span>{{ articles.length }}</span></a>
                <a class="nav-link" href="#saved">Saved</a>
                <a class="nav-link" href="#downloads">Downloads</a>
            </nav>
            <section class="feed-list" aria-labelledby="feeds-heading">
                <h2 id="feeds-heading">Feeds</h2>
                <p v-if="loading" class="muted">Loading feeds…</p>
                <a v-for="feed in feeds" :key="feed.id" class="feed-link" href="#latest">
                    <span>{{ feed.title }}</span>
                    <small>{{ feed.health_status }}</small>
                </a>
            </section>
            <button class="quiet-button" type="button" @click="signOut">Sign out</button>
        </aside>
        <section id="latest" class="content" aria-labelledby="latest-heading">
            <header class="content-header">
                <div>
                    <p class="eyebrow">Your reading queue</p>
                    <h2 id="latest-heading">Latest articles</h2>
                </div>
                <button class="quiet-button" type="button" :disabled="refreshing" @click="refresh">
                    {{ refreshing ? 'Refreshing…' : 'Refresh' }}
                </button>
            </header>
            <form class="capture-form" @submit.prevent="capture">
                <label class="sr-only" for="capture-url">Save a URL to Sinora</label>
                <input id="capture-url" v-model="captureUrl" type="url" placeholder="Save a page URL…">
                <button class="primary-button" type="submit">Save URL</button>
            </form>
            <p v-if="actionMessage" class="status" role="status">{{ actionMessage }}</p>
            <p v-if="loading" class="empty-state">Loading your feeds…</p>
            <p v-else-if="articles.length === 0" class="empty-state">No articles yet. Refresh your feeds or save a page to Sinora.</p>
            <ul v-else class="article-list">
                <li v-for="article in articles" :key="article.id" class="article-card" :class="{ 'is-read': article.is_read }">
                    <div>
                        <p class="article-source">{{ article.feed?.title }}</p>
                        <h3><a :href="article.url" target="_blank" rel="noreferrer" @click="updateState(article, { is_read: true })">{{ article.title }}</a></h3>
                        <p class="article-meta">{{ article.author || 'Unknown author' }}</p>
                        <div class="article-actions">
                            <button class="quiet-button" type="button" @click="updateState(article, { is_read: !article.is_read })">
                                {{ article.is_read ? 'Mark unread' : 'Mark read' }}
                            </button>
                            <button class="quiet-button" type="button" @click="updateState(article, { is_saved: !article.is_saved })">
                                {{ article.is_saved ? 'Unsave' : 'Save' }}
                            </button>
                            <button class="quiet-button" type="button" :disabled="article.downloaded_at" @click="download(article)">
                                {{ article.downloaded_at ? 'Downloaded' : 'Download' }}
                            </button>
                        </div>
                    </div>
                    <img v-if="article.image_url" :src="article.image_url" alt="">
                </li>
            </ul>
        </section>
    </main>
</template>
