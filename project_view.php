<?php

declare(strict_types=1);

/**
 * ПЗ №16 — READ: карточка проекта и связанные с ним ошибки.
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

$bugs      = project_bugs($pdo, $id);
$bugsCount = count($bugs);
$canManage = can_manage_project($project, $user);

$pageTitle = $project['name'];
$activeNav = 'projects';

require __DIR__ . '/partials/header.php';
?>
<nav class="breadcrumbs" aria-label="Навигация">
    <a href="projects.php">← Все проекты</a>
</nav>

<header class="page-head">
    <span class="eyebrow">ПЗ №16 · Проект #<?= (int) $project['id'] ?></span>
    <h1><?= e($project['name']) ?></h1>
    <p>Автор: <?= $project['author_email'] !== null ? e($project['author_email']) : 'не указан' ?>
        · создан <?= e(format_date((string) $project['created_at'])) ?>.</p>
</header>

<div class="tiles">
    <div class="tile">
        <span class="tile__label">ID проекта</span>
        <span class="tile__value">#<?= (int) $project['id'] ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Автор (owner_id)</span>
        <span class="tile__value tile__value--small"><?= $project['author_email'] !== null ? e($project['author_email']) : '—' ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Связанных ошибок</span>
        <span class="tile__value"><?= $bugsCount ?></span>
    </div>
</div>

<section class="panel project-view">
    <div class="project-view__head">
        <div>
            <h2 class="panel__title">Описание проекта</h2>
            <?php if (trim((string) $project['description']) !== ''): ?>
                <p class="bio"><?= nl2br(e((string) $project['description'])) ?></p>
            <?php else: ?>
                <p class="muted">Описание не заполнено.</p>
            <?php endif; ?>
        </div>

        <div class="project-view__actions">
            <?php if ($canManage): ?>
                <a class="btn btn--primary" href="project_edit.php?id=<?= (int) $project['id'] ?>">Редактировать</a>
                <?php if ($bugsCount === 0): ?>
                    <form class="inline-form" method="post" action="project_delete.php"
                          onsubmit="return confirm('Удалить выбранный проект?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $project['id'] ?>">
                        <button class="btn btn--danger" type="submit">Удалить проект</button>
                    </form>
                <?php else: ?>
                    <button class="btn btn--danger" type="button" disabled
                            title="Удаление запрещено: к проекту привязаны ошибки (bugs).">
                        Удалить проект
                    </button>
                <?php endif; ?>
            <?php endif; ?>
            <a class="btn btn--ghost" href="projects.php">К списку</a>
        </div>
    </div>

    <?php if (!$canManage): ?>
        <p class="notice notice--info">
            Редактирование и удаление доступно только владельцу проекта или администратору.
        </p>
    <?php elseif ($bugsCount > 0): ?>
        <p class="notice notice--warn">
            Удаление запрещено: к проекту привязаны ошибки (<code>bugs = <?= $bugsCount ?></code>).
        </p>
    <?php else: ?>
        <p class="notice notice--ok">
            К проекту не привязано ни одной ошибки — проект можно удалить.
        </p>
    <?php endif; ?>

    <h2 class="panel__title">Ошибки проекта</h2>

    <?php if ($bugs === []): ?>
        <p class="empty-state">Связанных ошибок нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Заголовок</th>
                    <th>Важность</th>
                    <th>Приоритет</th>
                    <th>Статус</th>
                    <th>Создана</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($bugs as $bug): ?>
                    <tr>
                        <td><span class="req-id">#<?= (int) $bug['bug_id'] ?></span></td>
                        <td><strong><?= e($bug['title']) ?></strong></td>
                        <td><?= e($bug['severity']) ?></td>
                        <td><?= e($bug['priority']) ?></td>
                        <td><?= e($bug['status']) ?></td>
                        <td><?= e(format_date((string) $bug['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
