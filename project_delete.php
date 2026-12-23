<?php

declare(strict_types=1);

/**
 * ПЗ №16 — DELETE: безопасное удаление проекта.
 *
 * Только POST + CSRF + проверка прав (владелец или администратор) +
 * запрет удаления, если к проекту привязаны ошибки в таблице bugs.
 */

require_once __DIR__ . '/project_helpers.php';

$userId = require_login();
$user   = current_user();

if ($user === null) {
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(
        405,
        'Метод не разрешён',
        'Удаление проекта выполняется только через POST-форму с CSRF-токеном.'
    );
}

require_csrf();

$pdo = db();
$id  = project_id_from_post();

if ($id <= 0) {
    abort_page(404, 'Проект не найден', 'Некорректный идентификатор проекта.');
}

$project = find_project($pdo, $id);

if ($project === null) {
    abort_page(404, 'Проект не найден', 'Запись с указанным ID отсутствует в базе данных.');
}

require_manage_project($project, $user);

if (count_project_bugs($pdo, $id) > 0) {
    flash('error', 'Удаление запрещено: к проекту привязаны ошибки (bugs).');
    redirect('project_view.php?id=' . $id);
}

$stmt = $pdo->prepare('DELETE FROM projects WHERE id = :id');
$stmt->execute([':id' => $id]);

flash('success', 'Проект «' . $project['name'] . '» удалён.');

redirect('projects.php');
