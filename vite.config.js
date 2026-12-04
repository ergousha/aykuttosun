import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/site.css',
                'resources/css/site-extra.css',
                'resources/js/site.js',
                'resources/css/panel-editor.css',
                'resources/js/panel/rich-editor-blocks.js',
                'resources/css/zoom-room.css',
                'resources/js/zoom-room.js',
            ],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            preserveEntrySignatures: 'exports-only',
        },
    },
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
