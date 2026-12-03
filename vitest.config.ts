import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

// Frontend unit tests. Times are checked in Nepal time, as members see them.
process.env.TZ = 'Asia/Kathmandu';

export default defineConfig({
    plugins: [vue()],
    test: {
        environment: 'happy-dom',
        include: ['tests/js/**/*.test.ts'],
        restoreMocks: true,
    },
});
