import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'resources/sw',
            filename: 'sw.js',
            outDir: 'public',
            injectRegister: false,
            manifest: false,
            includeManifestIcons: false,
            injectManifest: {
                globDirectory: 'public',
                // Hanya yang dipakai semua halaman. Aset lain disimpan sw.js saat pertama dibuka, jadi siswa tidak
                // mengunduh halaman admin. app-*.js berubah tiap build, sehingga simpanan versi lama ikut terhapus.
                globPatterns: [
                    'build/assets/app-*.{js,css}',
                    'offline.html',
                    'apple-touch-icon.png',
                ],
                dontCacheBustURLsMatching: /^\/?build\/assets\//,
                modifyURLPrefix: { '': '/' },
            },
        }),
    ]),
    build: {
        rolldownOptions: {
            output: {
                // Pustaka jarang berubah: setelah pembaruan aplikasi, pengguna tidak mengunduhnya lagi.
                codeSplitting: {
                    groups: [
                        {
                            name: 'react',
                            test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/,
                        },
                        {
                            name: 'inertia',
                            test: /node_modules[\\/]@inertiajs/,
                        },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'public/sw.js',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
