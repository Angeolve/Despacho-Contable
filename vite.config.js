import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/client.css', 'resources/css/admin.css', 'resources/js/client.js', 'resources/js/admin-catalog.js', 'resources/css/fiscal-capture.css', 'resources/css/fiscal-results.css', 'resources/js/fiscal-capture.js', 'resources/js/fiscal-simple.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
