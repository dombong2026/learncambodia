import { defineConfig } from '@playwright/test';
import base from './playwright.config.mjs';

export default defineConfig({
  ...base,
  testMatch: '**/public-detail-layout.spec.mjs',
  testIgnore: [],
  workers: 1,
  retries: 0,
});
