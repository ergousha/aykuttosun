import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/site.css', 'resources/css/site-extra.css', 'resources/js/site.js'],
            refresh: true,
        }),
    ],
    server: {
        // Docker'daki node servisi: konteyner dışından erişilebilsin, tarayıcı localhost'a bağlansın.
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        hmr: {
            host: 'localhost',
        },
        cors: {
            origin: ['http://localhost:8080'],
        },
        watch: {
            ignored: ['**/storage/framework/views/**', '**/vendor/**', '**/public/media/**'],
        },
    },
});
