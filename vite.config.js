import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/guest.css',
                'resources/js/guest.js',
            ],
            refresh: true,
            fonts: [
                google('DM Sans', {
                    weights: [400, 500, 600, 700],
                    styles: ['normal', 'italic'],
                    optimizedFallbacks: false,
                    preload: [
                        { weight: 400, style: 'normal' },
                        { weight: 600, style: 'normal' },
                        { weight: 700, style: 'normal' },
                    ],
                }),
                google('DM Serif Display', {
                    weights: [400],
                    styles: ['normal'],
                    optimizedFallbacks: false,
                    preload: true,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
