import { execFileSync } from 'node:child_process';

const E2E_EMAIL = 'e2e.playwright@demoind.test';

function runTinker(phpCode) {
  return execFileSync('php', ['artisan', 'tinker', `--execute=${phpCode}`], {
    cwd: process.cwd(),
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  });
}

export function prepareE2EUser() {
  const php = [
    `$u = App\\Models\\User::updateOrCreate(['email' => '${E2E_EMAIL}'], ['name' => 'E2E Playwright User', 'password' => 'password123', 'role' => 'user', 'email_verified_at' => now()]);`,
    `App\\Models\\Application::where('user_id', $u->id)->delete();`,
    `App\\Models\\UserDbCredential::where('user_id', $u->id)->delete();`,
    `echo 'PREPARED:' . $u->id;`,
  ].join(' ');
  return runTinker(php);
}

export function cleanupE2EUser() {
  const php = [
    `$u = App\\Models\\User::where('email', '${E2E_EMAIL}')->first();`,
    `if ($u) { App\\Models\\Application::where('user_id', $u->id)->delete(); App\\Models\\UserDbCredential::where('user_id', $u->id)->delete(); $u->tokens()->delete(); $u->delete(); }`,
    `echo 'CLEANED';`,
  ].join(' ');
  return runTinker(php);
}

export { E2E_EMAIL };
