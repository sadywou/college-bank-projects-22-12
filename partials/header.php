<?php

declare(strict_types=1);

/** @var string $pageTitle */
/** @var string $activeNav */
/** @var string $bodyClass */

$pageTitle = $pageTitle ?? APP_NAME;
$activeNav = $activeNav ?? '';
$bodyClass = $bodyClass ?? '';

$headerUserId = current_user_id();
$headerUser   = $headerUserId !== null ? find_user($headerUserId) : null;
$csrfValue    = csrf_token();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="<?= $headerUser ? 'profile.php' : 'login.php' ?>">
            <span class="brand__mark" aria-hidden="true">КБ</span>
            <span class="brand__text">
                <strong><?= e(APP_NAME) ?></strong>
                <span>student private banking</span>
            </span>
        </a>

        <?php if ($headerUser): ?>
            <div class="sidebar__user">
                <span class="avatar avatar--sm" aria-hidden="true"><?= e(mb_substr($headerUser['name'], 0, 1)) ?></span>
                <span class="sidebar__user-text">
                    <strong><?= e($headerUser['name']) ?></strong>
                    <span><?= e($headerUser['email']) ?></span>
                </span>
            </div>

            <nav class="sidenav" aria-label="Разделы кабинета">
                <a class="sidenav__link<?= $activeNav === 'profile' ? ' is-active' : '' ?>"
                   href="profile.php"<?= $activeNav === 'profile' ? ' aria-current="page"' : '' ?>>Личный кабинет</a>
                <a class="sidenav__link<?= $activeNav === 'edit' ? ' is-active' : '' ?>"
                   href="profile_edit.php"<?= $activeNav === 'edit' ? ' aria-current="page"' : '' ?>>Редактирование</a>
                <a class="sidenav__link<?= $activeNav === 'bughunter' ? ' is-active' : '' ?>"
                   href="bughunter.php"<?= $activeNav === 'bughunter' ? ' aria-current="page"' : '' ?>>BugHunter · ПЗ №13</a>
                <a class="sidenav__link<?= $activeNav === 'projects' ? ' is-active' : '' ?>"
                   href="projects.php"<?= $activeNav === 'projects' ? ' aria-current="page"' : '' ?>>Проекты · ПЗ №16</a>
            </nav>

            <div class="sidebar__foot">
                <span class="sidebar__caption">Сессия активна</span>
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfValue) ?>">
                    <button class="btn btn--ghost btn--block" type="submit">Выйти</button>
                </form>
            </div>
        <?php else: ?>
            <div class="sidebar__pitch">
                <span class="eyebrow">Личный кабинет</span>
                <p>Профиль, навыки и заявки студента — в одном защищённом пространстве.</p>
                <ul class="pitch">
                    <li>Доступ только после авторизации</li>
                    <li>Данные привязаны к сессии</li>
                    <li>Сохранение в SQLite через PDO</li>
                </ul>
            </div>
        <?php endif; ?>
    </aside>

    <div class="workspace">
        <main class="page<?= $bodyClass === 'is-auth' ? ' page--auth' : '' ?>">
            <?php foreach (['success' => 'flash--ok', 'error' => 'flash--err'] as $flashType => $flashClass): ?>
                <?php if ($flashMessage = take_flash($flashType)): ?>
                    <div class="flash <?= $flashClass ?>"
                         role="<?= $flashType === 'error' ? 'alert' : 'status' ?>"><?= e($flashMessage) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
