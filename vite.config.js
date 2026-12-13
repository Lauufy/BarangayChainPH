import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    build: {
        target: ['chrome80', 'edge80', 'firefox78', 'safari14'],
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/reports.js', 'resources/js/identity/face-camera.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        // Browsers lowercase the Herd hostname during the WebSocket handshake.
        allowedHosts: ['barangaychainph.test'],
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
