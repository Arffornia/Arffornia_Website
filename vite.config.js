import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    server: {
        // host: '0.0.0.0',
        host: 'localhost',
        port: 5173,
        strictPort: true,
        watch: {
            usePolling: true,
        },
    },
    plugins: [
        laravel({
            input: [ 'resources/css/app.css', 'public/css/components/notification.css', 'resources/js/app.js', 'resources/js/ui.ts', 'resources/js/skinviewer.js', 'resources/js/profile.ts', 'resources/js/shop.js', 'resources/js/vote.js', 'resources/js/notification.js', 'resources/js/progression.ts', 'resources/js/progression-editor.ts', 'resources/js/progression-embed.ts', 'resources/js/home.ts', 'resources/js/mods.ts', 'resources/js/badges.ts', 'resources/js/admin-achievements.ts' ],
            refresh: true,
        }),
    ],
});
