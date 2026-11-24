import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'storage/**',
            'bootstrap/cache/**',
            'coverage/**',
            'database/legacy/**',
        ],
    },
    js.configs.recommended,
    {
        files: ['resources/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: { ...globals.browser },
        },
    },
    {
        // Service worker: /sw.js olarak sunulur (App\\Support\\Site\\ServiceWorker başına SW_CONFIG ekler).
        files: ['resources/js/service-worker.js'],
        languageOptions: {
            sourceType: 'script',
            globals: { ...globals.serviceworker },
        },
    },
    {
        files: ['*.js', 'docker/**/*.{js,mjs}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: { ...globals.node },
        },
    },
    {
        // Gerçek tarayıcı denetimleri (Node'da çalışır, page.evaluate geri çağrıları tarayıcıda).
        files: ['tests/Browser/**/*.mjs'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: { ...globals.node, ...globals.browser },
        },
    },
];
