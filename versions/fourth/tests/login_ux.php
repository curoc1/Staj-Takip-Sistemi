<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/fixtures.php';

use STS\Http\Kernel;

function loginRequest(Kernel $kernel, string $method, string $path, int $status, array $fields = []): string
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_POST = $fields;
    http_response_code(200);
    ob_start();
    try {
        $kernel->handle();
        Assert::same($status, http_response_code(), "$method $path");
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
        session_write_close();
    }
}

function formToken(string $html): string
{
    Assert::true(preg_match('/name="_csrf" value="([^"]+)"/', $html, $matches) === 1, 'Expected a usable form');
    return $matches[1];
}

$env = new TestEnv(bootstrapAdmin: false);
try {
    $app = $env->app;
    $kernel = new Kernel($app);
    $password = bin2hex(random_bytes(12));
    $username = '0532-123-4567';
    $phone = '5321234567';
    $guardian = $app->userRepository->insert([
        'role' => 'guardian', 'username' => 'veli.test', 'phone_login' => $phone, 'password' => $password,
    ], $env->clock->now());
    $admin = $app->userRepository->insert([
        'role' => 'admin', 'username' => $username, 'email' => 'admin@example.test', 'password' => $password,
    ], $env->clock->now());
    $auditCount = fn() => $app->db->one('SELECT COUNT(*) AS n FROM audit_logs')['n'];
    $credentials = ['identifier' => 'admin@example.test', 'password' => $password];

    $first = formToken(loginRequest($kernel, 'GET', '/login', 200));
    $second = formToken(loginRequest($kernel, 'GET', '/login', 200));
    loginRequest($kernel, 'POST', '/login', 303, $credentials + ['_csrf' => $first]);
    $authenticatedToken = $_SESSION['csrf'];
    $count = $auditCount();
    foreach ([$second, $authenticatedToken] as $token) {
        loginRequest($kernel, 'POST', '/login', 303, [
            '_csrf' => $token, 'identifier' => $phone, 'password' => $password,
        ]);
        Assert::same($admin, $_SESSION['uid']);
        Assert::same($count, $auditCount(), 'Second tab must skip authentication');
    }

    loginRequest($kernel, 'POST', '/logout', 403, ['_csrf' => $second]);
    Assert::same($admin, $_SESSION['uid']);
    loginRequest($kernel, 'POST', '/logout', 303, ['_csrf' => $authenticatedToken]);
    $count = $auditCount();
    loginRequest($kernel, 'POST', '/logout', 303, ['_csrf' => $authenticatedToken]);
    Assert::same($count, $auditCount(), 'Repeated logout must skip audit');

    $retry = loginRequest($kernel, 'POST', '/login', 403, $credentials + ['_csrf' => $second]);
    Assert::contains('value="admin@example.test"', $retry);
    Assert::contains('şifrenizi tekrar girin', $retry);
    Assert::false(str_contains($retry, $password), 'Password appeared in retry form');
    Assert::same($count, $auditCount(), 'Expired form must skip authentication');
    $fresh = formToken($retry);
    Assert::true($fresh !== $second);
    loginRequest($kernel, 'POST', '/login', 303, $credentials + ['_csrf' => $fresh]);
    $env->clock->advance($app->config->sessionIdleSeconds + 1);
    $count = $auditCount();
    loginRequest($kernel, 'POST', '/logout', 303, ['_csrf' => $_SESSION['csrf']]);
    Assert::same($count, $auditCount());
    Assert::contains('hareketsizlik', loginRequest($kernel, 'GET', '/login', 200));

    Assert::same($admin, $app->auth->login($username, $password)['id']);
    Assert::same($guardian, $app->auth->login('+90 (532) 123 45 67', $password)['id']);

    $wrongPassword = bin2hex(random_bytes(12));
    foreach ([401, 423] as $status) {
        $previousAttempts = $status === 423 ? $app->config->lockAttempts - 1 : 0;
        $app->userRepository->attempts($admin, $previousAttempts, null);
        $token = formToken(loginRequest($kernel, 'GET', '/login', 200));
        loginRequest($kernel, 'POST', '/login', 303, [
            '_csrf' => $token, 'identifier' => $username, 'password' => $wrongPassword,
        ]);
        Assert::false(str_contains(serialize($_SESSION), $wrongPassword), 'Password persisted across redirect');
        $count = $auditCount();
        $retry = loginRequest($kernel, 'GET', '/login', $status);
        Assert::contains('value="' . $username . '"', $retry);
        Assert::contains($status === 423 ? 'Geçici giriş kilidi' : 'Giriş bilgileri geçersiz', $retry);
        Assert::false(str_contains($retry, $wrongPassword));
        $token = formToken(loginRequest($kernel, 'GET', '/login', 200));
        Assert::same($count, $auditCount(), 'Refreshing the retry form must skip authentication');
        Assert::same($previousAttempts + 1, $app->userRepository->byId($admin)['failed_attempts']);
        if ($status === 423) {
            loginRequest($kernel, 'POST', '/login', 303, $credentials + ['_csrf' => $token]);
            $token = formToken(loginRequest($kernel, 'GET', '/login', 423));
            $env->clock->advance($app->config->lockSeconds + 1);
        }
        loginRequest($kernel, 'POST', '/login', 303, $credentials + ['_csrf' => $token]);
        Assert::same($admin, $_SESSION['uid']);
        Assert::same(0, $app->userRepository->byId($admin)['failed_attempts']);
        loginRequest($kernel, 'POST', '/logout', 303, ['_csrf' => $_SESSION['csrf']]);
    }

    $teacher = $app->userRepository->insert([
        'role' => 'teacher', 'username' => 'ismail', 'password' => $password,
    ], $env->clock->now());
    $token = formToken(loginRequest($kernel, 'GET', '/login', 200));
    loginRequest($kernel, 'POST', '/login', 303, [
        '_csrf' => $token, 'identifier' => 'İSMAİL', 'password' => $password,
    ]);
    Assert::same($teacher, $_SESSION['uid'] ?? null);
    $app->userRepository->reset($teacher, bin2hex(random_bytes(12)), $env->clock->now());
    loginRequest($kernel, 'GET', '/', 303);
    Assert::contains('Lütfen yeniden giriş yapınız.', loginRequest($kernel, 'GET', '/login', 200));
    Assert::same(null, $_SESSION['uid'] ?? null);

    $legacy = $app->userRepository->insert([
        'role' => 'student', 'username' => 'İsmaİl', 'password' => $password,
    ], $env->clock->now());
    Assert::same($legacy, $app->auth->login('İSMAİL', $password)['id']);
    Assert::same(null, $app->userRepository->byIdentifier('ısmail'));
    Assert::same(null, $app->userRepository->byIdentifier('ADMİN@example.test'));

    $official = $app->userRepository->insert([
        'role' => 'workplace', 'username' => 'official', 'password' => $password,
    ], $env->clock->now());
    $app->userRepository->reset($teacher, $password, $env->clock->now());
    foreach (['admin@example.test' => $admin, 'ismail' => $teacher, 'İsmaİl' => $legacy,
        '+90 (532) 123 45 67' => $guardian, 'official' => $official] as $identifier => $id) {
        $token = formToken(loginRequest($kernel, 'GET', '/login', 200));
        loginRequest($kernel, 'POST', '/login', 303, [
            '_csrf' => $token, 'identifier' => $identifier, 'password' => $password,
        ]);
        Assert::same($id, $_SESSION['uid']);
        loginRequest($kernel, 'GET', '/', $id === $admin ? 303 : 200);
        loginRequest($kernel, 'POST', '/logout', 303, ['_csrf' => $_SESSION['csrf']]);
    }
    echo "Login UX checks passed (" . Assert::$assertions . " assertions).\n";
} finally {
    $env->cleanup();
}
