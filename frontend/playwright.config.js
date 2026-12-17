import { defineConfig } from '@playwright/test';
import process from 'node:process';

const browserChannel = process.env.PLAYWRIGHT_BROWSER_CHANNEL || 'msedge';

export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  workers: 2,
  reporter: 'list',
  use: {
    baseURL: 'http://127.0.0.1:4173',
    browserName: 'chromium',
    channel: browserChannel,
    headless: true,
    trace: 'retain-on-failure',
  },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 4173 --strictPort',
    url: 'http://127.0.0.1:4173',
    reuseExistingServer: !process.env.CI,
    timeout: 30_000,
    env: {
      VITE_API_URL: process.env.VITE_API_URL || '/api',
      CAMDIX_API_PROXY_TARGET: process.env.CAMDIX_API_PROXY_TARGET || 'http://127.0.0.1:8000',
    },
  },
});
