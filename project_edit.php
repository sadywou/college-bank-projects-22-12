<?php

declare(strict_types=1);

/**
 * ПЗ №16 — UPDATE: редактирование проекта.
 *
 * ID из GET -> проверка существования (404) -> проверка прав (403) ->
 * POST + CSRF -> валидация -> подготовленный UPDATE.
 */

require_once __DIR__ . '/project_helpers.php';

$userId = require_login();
$user   = current_user();

if ($user === null) {
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

$pdo = db();
$id  = project_id_from_get();

if ($id <= 0) {
    abort_page(404, 'Проект не найден', 'Некорректный идентификатор проекта.');
}

$project = find_project($pdo, $id);

if ($project === null) {
    abort_page(404, 'Проект не найден', 'Запись с указанным ID отсутствует в базе данных.');
}

require_manage_project($project, $user);

$errors = [];
$form   = [
    'name'        => (string) $project['name'],
    'description' => (string) $project['description'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    [$form, $errors] = validate_project_form($_POST);

    if ($errors === []) {
        $stmt = $pdo->prepare(
            'UPDATE projects
             SET name = :name, description = :description
             WHERE id = :id'
        );
        $stmt->execute([
            ':name'        => $form['name'],
            ':description' => $form['description'],
            ':id'          => $id,
        ]);

        flash('success', 'Проект «' . $form['name'] . '» обновлён.');

        redirect('project_view.php?id=' . $id);
    }

    http_response_code(422);
}

$pageTitle   = 'Редактирование проекта';
$activeNav   = 'projects';
$formAction  = 'project_edit.php?id=' . $id;
$submitLabel = 'Сохранить изменения';
$cancelUrl   = 'project_view.php?id=' . $id;

require __DIR__ . '/partials/header.php';
?>
<nav class="breadcrumbs" aria-label="Навигация">
    <a href="projects.php">← Все проекты</a>
    <span aria-hidden="true">/</span>
    <a href="project_view.php?id=<?= $id ?>"><?= e($project['name']) ?></a>
</nav>

<header class="page-head">
    <span class="eyebrow">ПЗ №16 · Изменение записи</span>
    <h1>Редактирование проекта</h1>
    <p>Проект #<?= $id ?> · автор:
        <?= $project['author_email'] !== null ? e($project['author_email']) : 'не указан' ?>.
        Изменяются только поля <code>name</code> и <code>description</code>;
        автор и дата создания сохраняются.</p>
</header>

<div class="form-layout">
    <?php require __DIR__ . '/partials/project_form.php'; ?>

    <aside class="panel panel--aside">
        <h2 class="panel__title">Права доступа</h2>
        <ul class="pitch">
            <li>Право на изменение проверяется на сервере до сохранения</li>
            <li>Владелец: <code>owner_id === user_id</code></li>
            <li>Администратор: роль <code>admin</code> — доступ к любому проекту</li>
            <li>UPDATE выполняется строго по <code>WHERE id = :id</code></li>
        </ul>
    </aside>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
