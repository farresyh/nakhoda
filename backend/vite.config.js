import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            // No `fonts:` option on purpose. `laravel-vite-plugin/fonts`' bunny()
            // helper downloads the font during the build, so a deployment can fail
            // on a network blip (it did, on 2026-10-26: ConnectTimeoutError during
            // `npm run build`) while the previous release keeps serving. This app is
            // API-only — the only page that loads the bundle is Laravel's welcome
            // view at `/` — so it uses the system sans stack instead.
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
