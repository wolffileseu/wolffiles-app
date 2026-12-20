import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Filament-Admin-Theme: eigener Build (Tailwind 4), getrennt vom Frontend (Tailwind 3).
export default defineConfig({
    // postcss.config.js (Tailwind 3 fürs Frontend) hier nicht anwenden
    css: { postcss: { plugins: [] } },
    plugins: [
        laravel({
            input: ['resources/css/filament/admin/theme.css'],
            buildDirectory: 'build-admin',
            refresh: false,
        }),
        tailwindcss(),
    ],
});
