import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/theme.js', 'resources/js/inertia.js'],
            refresh: true,
        }),
        vue(),
    ],
    server: {
        // Open this address while developing: one origin for pages, files and reload, as the CSP requires.
        // Local only: never expose it to a network.
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        proxy: {
            // Everything that is not one of Vite's own paths. The Host header is kept, so Laravel knows the address.
            '^/(?!@vite/|@id/|@fs/|__|resources/|node_modules/)': { target: 'http://127.0.0.1:8000', changeOrigin: false },
        },
        // The error overlay uses inline styles, which the policy blocks. Errors still show in the terminal.
        hmr: { overlay: false },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
