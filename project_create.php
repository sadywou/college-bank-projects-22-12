<?php

declare(strict_types=1);

/**
 * ПЗ №16 — CREATE: создание проекта.
 *
 * POST + CSRF, серверная валидация, подготовленный INSERT;
 * owner_id берётся только из сессии ($_SESSION['user_id']).
 */

require_once __DIR__ . '/project_helpers.php';

$userId = require_login();
$user   = current_user();

if ($user === null) {
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

$pdo    = db();
$errors = [];
$form   = ['name' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    [$form, $errors] = validate_project_form($_POST);

    if ($errors === []) {
        $stmt = $pdo->prepare(
            'INSERT INTO projects (name, description, created_at, owner_id)
             VALUES (:name, :description, datetime(\'now\'), :owner_id)'
        );
        $stmt->execute([
            ':name'        => $form['name'],
            ':description' => $form['description'],
            ':owner_id'    => $userId,
        ]);

        $newId = (int) $pdo->lastInsertId();
        flash('success', 'Проект «' . $form['name'] . '» создан.');

        redirect('project_view.php?id=' . $newId);
    }

    http_response_code(422);
}

$pageTitle   = 'Новый проект';
$activeNav   = 'projects';
$formAction  = 'project_create.php';
$submitLabel = 'Создать проект';
$cancelUrl   = 'projects.php';

require __DIR__ . '/partials/header.php';
?>
<header class="page-head">
    <span class="eyebrow">ПЗ №16 · Создание записи</span>
    <h1>Новый проект</h1>
    <p>Проект будет сохранён в таблице <code>projects</code> через подготовленный
        <code>INSERT</code>. Автор проекта автоматически определяется по текущей сессии.</p>
</header>

<div class="form-layout">
    <?php require __DIR__ . '/partials/project_form.php'; ?>

    <aside class="panel panel--aside">
        <h2 class="panel__title">Как это работает</h2>
        <ul class="pitch">
            <li>Форма отправляет POST-запрос с CSRF-токеном</li>
            <li>Название проверяется на сервере (2–150 символов)</li>
            <li>PDO prepare + execute исключает SQL-инъекции</li>
            <li>Автор берётся из <code>$_SESSION['user_id']</code>, а не из формы</li>
            <li>Вывод экранируется через <code>htmlspecialchars()</code></li>
        </ul>
    </aside>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
