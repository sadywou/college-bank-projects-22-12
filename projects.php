<?php

declare(strict_types=1);

/**
 * ПЗ №16 — CRUD-модуль проектов BugHunter.
 *
 * READ: список проектов с автором (users.email) и числом связанных ошибок.
 */

require_once __DIR__ . '/project_helpers.php';

$userId = require_login();
$user   = find_user($userId);

if ($user === null) {
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

$pdo = db();

$projects = $pdo->query(
    'SELECT p.id, p.name, p.description, p.created_at, p.owner_id,
            u.email AS author_email, u.name AS author_name,
            (SELECT COUNT(*) FROM bugs b WHERE b.project_id = p.id) AS bugs_count
     FROM projects p
     LEFT JOIN users u ON u.id = p.owner_id
     ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();

$totalBugs = 0;

foreach ($projects as $project) {
    $totalBugs += (int) $project['bugs_count'];
}

$pageTitle = 'Проекты BugHunter';
$activeNav = 'projects';

require __DIR__ . '/partials/header.php';
?>
<header class="page-head">
    <span class="eyebrow">ПЗ №16 · BugHunter</span>
    <h1>Проекты</h1>
    <p>CRUD-модуль управления проектами: просмотр списка, создание, редактирование
        и безопасное удаление записей. Редактировать и удалять проект может только
        его владелец или администратор.</p>
</header>

<div class="tiles">
    <div class="tile">
        <span class="tile__label">Проектов в системе</span>
        <span class="tile__value"><?= count($projects) ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Связанных ошибок</span>
        <span class="tile__value"><?= $totalBugs ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Ваша роль</span>
        <span class="tile__value"><?= user_is_admin($user) ? 'admin' : 'user' ?></span>
    </div>
</div>

<section class="panel pz-section">
    <div class="toolbar">
        <div>
            <h2 class="pz-section__title">Список проектов</h2>
            <p class="pz-section__lead">Название, описание, автор (логин из
                <code>users</code>), дата создания и действия по записи.</p>
        </div>
        <a class="btn btn--primary" href="project_create.php">+ Новый проект</a>
    </div>

    <?php if ($projects === []): ?>
        <p class="empty-state">Проектов пока нет. Создайте первый проект кнопкой
            «Новый проект».</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table projects-table">
                <thead>
                <tr>
                    <th>Название и описание</th>
                    <th>Автор</th>
                    <th>Дата создания</th>
                    <th>Ошибки</th>
                    <th>Действия</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $project): ?>
                    <?php
                    $id         = (int) $project['id'];
                    $bugsCount  = (int) $project['bugs_count'];
                    $canManage  = can_manage_project($project, $user);
                    $description = trim((string) $project['description']);
                    ?>
                    <tr>
                        <td class="project-cell">
                            <span class="req-id">#<?= $id ?></span>
                            <a class="project-name" href="project_view.php?id=<?= $id ?>">
                                <?= e($project['name']) ?>
                            </a>
                            <p class="project-desc">
                                <?php if ($description === ''): ?>
                                    <span class="muted">Без описания</span>
                                <?php else: ?>
                                    <?= e(mb_strimwidth($description, 0, 140, '…')) ?>
                                <?php endif; ?>
                            </p>
                        </td>
                        <td>
                            <?php if ($project['author_email'] !== null): ?>
                                <?php $authorParts = explode('@', (string) $project['author_email'], 2); ?>
                                <span class="author-login" title="<?= e($project['author_email']) ?>"><?= e($authorParts[0]) ?><?php if (isset($authorParts[1])): ?><wbr>@<?= e($authorParts[1]) ?><?php endif; ?></span>
                            <?php else: ?>
                                <span class="muted">не указан</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_date((string) $project['created_at'])) ?></td>
                        <td>
                            <span class="bugs-badge<?= $bugsCount > 0 ? ' bugs-badge--has' : '' ?>">
                                <?= $bugsCount ?>
                            </span>
                        </td>
                        <td>
                            <div class="row-actions">
                                <a class="btn btn--ghost btn--sm" href="project_view.php?id=<?= $id ?>">Открыть</a>
                                <?php if ($canManage): ?>
                                    <a class="btn btn--ghost btn--sm" href="project_edit.php?id=<?= $id ?>">Изменить</a>
                                    <form class="inline-form" method="post" action="project_delete.php"
                                          onsubmit="return confirm('Удалить выбранный проект?');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= $id ?>">
                                        <button class="btn btn--danger btn--sm" type="submit">Удалить</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <ul class="legend project-legend">
        <li><span class="perm perm--r">R</span> просмотр доступен всем авторизованным</li>
        <li><span class="perm perm--u">U</span> изменение — владелец или admin</li>
        <li><span class="perm perm--d">D</span> удаление — владелец или admin, если <code>bugs = 0</code></li>
    </ul>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
