import { createApp } from 'vue';
import SinoraApp from './components/SinoraApp.vue';
import '../css/app.css';

createApp(SinoraApp).mount('#app');

/**
 * Register the service worker required for the installed PWA share target.
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}
