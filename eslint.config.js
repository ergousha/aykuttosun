import js from '@eslint/js';
import globals from 'globals';
import senaryo from './tests/senaryolar/araclar/eslint-data-test.js';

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
            'tests/senaryolar/sonuclar/**',
            'sast/**',
            '.lighthouseci/**',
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
        files: ['*.js', 'docker/**/*.{js,mjs}', 'tests/senaryolar/araclar/**/*.{js,mjs}'],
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
    // Senaryo testleri (Cypress, TG-TST-04): öğeler yalnızca data-test ile seçilir.
    {
        files: [
            'tests/senaryolar/adimlar/**/*.js',
            'tests/senaryolar/destek/**/*.js',
            'tests/senaryolar/*/adimlar/**/*.js',
        ],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.mocha,
                cy: 'readonly',
                Cypress: 'readonly',
                expect: 'readonly',
                assert: 'readonly',
            },
        },
        plugins: { senaryo },
        rules: { 'senaryo/data-test-secici': 'error' },
    },
];
