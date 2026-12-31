import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig, lazyPlugins } from 'vite-plus';

function fileMd5(relativePath: string): string {
    const content = readFileSync(resolve(relativePath));

    return createHash('md5').update(content).digest('hex');
}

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
                globPatterns: [
                    'build/assets/**/*.{js,css,png,woff2}',
                    'offline.html',
                    'icons/icon-192.png',
                    'icons/icon-512.png',
                    'icons/icon-512-maskable.png',
                    'apple-touch-icon.png',
                ],
                dontCacheBustURLsMatching: /^\/?build\/assets\//,
                additionalManifestEntries: [
                    {
                        url: '/images/logo-sekolah.png?v=2',
                        revision: fileMd5('public/images/logo-sekolah.png'),
                    },
                    {
                        url: '/images/logo-osis.png',
                        revision: fileMd5('public/images/logo-osis.png'),
                    },
                ],
                manifestTransforms: [
                    (entries) => ({
                        manifest: entries.map((entry) => ({
                            ...entry,
                            url: entry.url.startsWith('/')
                                ? entry.url
                                : `/${entry.url}`,
                        })),
                        warnings: [],
                    }),
                ],
            },
        }),
    ]),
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
