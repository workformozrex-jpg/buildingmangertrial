import { defineConfig } from '@playwright/test';

export function suite(name) {
  const live = name === 'live';
  const servers = [{
    command: 'node node_modules/vite/bin/vite.js --config tests/vite.config.js',
    url: 'http://127.0.0.1:18080/login',
    reuseExistingServer: false,
    env: { VITE_API_URL: '/api' },
  }];
  if (live) {
    if (!process.env.BM_API_DIR) throw new Error('Start a disposable database and API with bash tests/run.sh live');
    servers.unshift({
      command: 'php -S 127.0.0.1:18081 -t public public/index.php',
      cwd: process.env.BM_API_DIR,
      url: 'http://127.0.0.1:18081/up',
      reuseExistingServer: false,
    });
  }
  return defineConfig({
    testDir: './tests/' + name,
    outputDir: '../test-results/' + name,
    forbidOnly: true,
    workers: live ? 1 : 2,
    retries: 0,
    timeout: 30000,
    reporter: [['list'], ['junit', { outputFile: '../test-results/' + name + '.xml' }]],
    use: {
      baseURL: 'http://127.0.0.1:18080',
      browserName: 'chromium',
      launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined },
      timezoneId: 'Asia/Kolkata',
      locale: 'en-IN',
      trace: 'retain-on-failure',
      screenshot: 'only-on-failure',
    },
    webServer: servers,
  });
}

export default suite('browser');
