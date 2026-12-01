import { defineConfig } from 'vitest/config';
import { pterodactylTestAliases, pterodactylTestSetup, pterodactylTestDirectory } from '@pterodactyl/sdk/vitest';

export default defineConfig({
    server: { fs: { allow: [process.cwd(), pterodactylTestDirectory] } },
    // The panel checkout may sit inside this repository (CI: `.panel`) with its own node_modules. Two copies of
    // React break hooks ("Cannot read properties of null (reading 'useSyncExternalStore')"), so always use ours.
    resolve: { alias: pterodactylTestAliases(), dedupe: ['react', 'react-dom'] },
    test: {
        environment: 'jsdom',
        setupFiles: [pterodactylTestSetup],
        // Only this extension's own tests: never the panel checkout's (or any dependency's) specs.
        include: ['src/**/*.{test,spec}.{ts,tsx}'],
        exclude: ['**/node_modules/**', '.panel/**', 'dist/**'],
    },
});
