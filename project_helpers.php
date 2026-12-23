<?php

declare(strict_types=1);

/**
 * Общие функции CRUD-модуля проектов BugHunter (ПЗ №16).
 */

require_once __DIR__ . '/functions.php';

/**
 * Проект по ID вместе с логином автора (users.email) и именем.
 */
function find_project(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.description, p.created_at, p.owner_id,
                u.email AS author_email, u.name AS author_name
         FROM projects p
         LEFT JOIN users u ON u.id = p.owner_id
         WHERE p.id = :id'
    );
    $stmt->execute([':id' => $id]);
    $project = $stmt->fetch();

    return $project === false ? null : $project;
}

/**
 * Список ошибок, привязанных к проекту (для просмотра и запрета удаления).
 */
function project_bugs(PDO $pdo, int $projectId): array
{
    $stmt = $pdo->prepare(
        'SELECT bug_id, title, severity, priority, status, created_at
         FROM bugs
         WHERE project_id = :id
         ORDER BY created_at DESC, bug_id DESC'
    );
    $stmt->execute([':id' => $projectId]);

    return $stmt->fetchAll();
}

function count_project_bugs(PDO $pdo, int $projectId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM bugs WHERE project_id = :id');
    $stmt->execute([':id' => $projectId]);

    return (int) $stmt->fetchColumn();
}

/**
 * Управлять проектом (редактировать/удалять) может владелец или администратор.
 */
function can_manage_project(array $project, array $user): bool
{
    if (user_is_admin($user)) {
        return true;
    }

    return $project['owner_id'] !== null
        && (int) $project['owner_id'] === (int) $user['id'];
}

/**
 * Серверная проверка прав: 403, если пользователь не владелец и не администратор.
 */
function require_manage_project(array $project, array $user): void
{
    if (!can_manage_project($project, $user)) {
        abort_page(
            403,
            'Доступ запрещён',
            'Редактировать и удалять проект может только его владелец или администратор.'
        );
    }
}

/**
 * ID из GET-параметра ?id=... (целое положительное число).
 */
function project_id_from_get(): int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    return ($id !== false && $id !== null && $id > 0) ? (int) $id : 0;
}

/**
 * ID из POST-поля id (используется при удалении).
 */
function project_id_from_post(): int
{
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    return ($id !== false && $id !== null && $id > 0) ? (int) $id : 0;
}

/**
 * Серверная валидация формы проекта.
 *
 * @return array{0: array{name: string, description: string}, 1: array<string, string>}
 */
function validate_project_form(array $source): array
{
    $form = [
        'name'        => trim((string) ($source['name'] ?? '')),
        'description' => trim((string) ($source['description'] ?? '')),
    ];

    $errors = [];

    if ($form['name'] === '') {
        $errors['name'] = 'Введите название проекта';
    } elseif (mb_strlen($form['name']) < 2) {
        $errors['name'] = 'Название должно содержать минимум 2 символа';
    } elseif (mb_strlen($form['name']) > 150) {
        $errors['name'] = 'Название не должно превышать 150 символов';
    }

    if (mb_strlen($form['description']) > 2000) {
        $errors['description'] = 'Описание не должно превышать 2000 символов';
    }

    return [$form, $errors];
}

/**
 * Страница ошибки (403/404 и т.п.) в общем оформлении сайта.
 */
function abort_page(int $status, string $title, string $message): never
{
    http_response_code($status);

    $pageTitle = $title;
    $activeNav = 'projects';

    require __DIR__ . '/partials/header.php';
    ?>
    <header class="page-head">
        <span class="eyebrow">Ошибка <?= (int) $status ?></span>
        <h1><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
    </header>

    <section class="panel">
        <p><a class="btn btn--primary" href="projects.php">К списку проектов</a></p>
    </section>
    <?php
    require __DIR__ . '/partials/footer.php';
    exit;
}
