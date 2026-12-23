import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor-vue',
                            test: /node_modules\/(vue|@vue|@inertiajs|axios)\//,
                        },
                        {
                            name: 'vendor-charts',
                            test: /node_modules\/chart\.js\//,
                        },
                        {
                            name: 'vendor-icons',
                            test: /node_modules\/lucide-vue-next\//,
                        },
                        {
                            name: 'vendor-firebase',
                            test: /node_modules\/@?firebase\//,
                        },
                    ],
                },
            },
        },
    },
});
