<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Старт сессии с безопасными параметрами cookie.
 */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('college_bank_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);

    session_start();
}

/**
 * Экранирование любого значения перед выводом в HTML (защита от XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * ID пользователя из сессии. Единственный разрешённый источник идентификатора.
 */
function current_user_id(): ?int
{
    start_session();

    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/**
 * Проверка авторизации для закрытых страниц.
 */
function require_login(): int
{
    $userId = current_user_id();

    if ($userId === null) {
        flash('error', 'Для доступа к личному кабинету войдите в систему.');
        redirect('login.php');
    }

    return $userId;
}

function find_user(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT id, email, name, bio, skills, role, created_at
         FROM users
         WHERE id = ?'
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    return $user === false ? null : $user;
}

/**
 * Текущий пользователь из сессии (или null для гостя).
 */
function current_user(): ?array
{
    $userId = current_user_id();

    return $userId === null ? null : find_user($userId);
}

/**
 * Проверка роли администратора (используется для прав на проекты BugHunter).
 */
function user_is_admin(?array $user): bool
{
    return $user !== null && ($user['role'] ?? 'user') === 'admin';
}

function csrf_token(): string
{
    start_session();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

/**
 * Отклоняет POST-запрос без валидного CSRF-токена.
 */
function require_csrf(): void
{
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        header('Content-Type: text/html; charset=UTF-8');
        exit(
            '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>400</title></head>'
            . '<body style="font-family:system-ui;padding:40px">'
            . '<h1>400 — неверный CSRF-токен</h1>'
            . '<p>Обновите страницу и повторите действие.</p></body></html>'
        );
    }
}

function flash(string $type, string $message): void
{
    start_session();
    $_SESSION['flash'][$type] = $message;
}

function take_flash(string $type): ?string
{
    start_session();

    if (!isset($_SESSION['flash'][$type])) {
        return null;
    }

    $message = (string) $_SESSION['flash'][$type];
    unset($_SESSION['flash'][$type]);

    return $message;
}

/**
 * Разбор строки навыков: "php,  sql ,, html" -> ['php', 'sql', 'html'].
 */
function split_skills(string $raw): array
{
    $parts = preg_split('/\s*[,;]\s*/u', $raw);

    if ($parts === false) {
        return [];
    }

    $parts = array_filter($parts, static fn (string $part): bool => $part !== '');

    return array_values(array_unique($parts));
}

/**
 * '2025-09-01 09:00:00' (UTC) -> '01.09.2025'.
 */
function format_date(string $sqliteDate): string
{
    $date = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i:s',
        $sqliteDate,
        new DateTimeZone('UTC')
    );

    if ($date === false) {
        return $sqliteDate;
    }

    return $date->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y');
}
