<?php

declare(strict_types=1);

/**
 * Колледж.Банк — конфигурация приложения и подключение к SQLite через PDO.
 *
 * База данных по умолчанию: data/app.sqlite.
 * Путь можно переопределить переменной окружения APP_DB_FILE (используется автотестами).
 */

const APP_NAME        = 'Колледж.Банк';
const DEFAULT_DB_FILE = __DIR__ . '/data/app.sqlite';

function db_file(): string
{
    $custom = getenv('APP_DB_FILE');

    return ($custom !== false && $custom !== '') ? $custom : DEFAULT_DB_FILE;
}

/**
 * Единое подключение к базе (ленивая инициализация, один PDO на запрос).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $file = db_file();
    $dir  = dirname($file);

    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать каталог для базы данных: ' . $dir);
    }

    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    init_schema($pdo);

    return $pdo;
}

/**
 * Схема базы, миграции и демонстрационные данные.
 *
 * Существующие таблицы и данные не удаляются: недостающие колонки
 * добавляются миграциями (например, projects.owner_id).
 */
function init_schema(PDO $pdo): void
{
    $pdo->exec(
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            email         TEXT    NOT NULL UNIQUE,
            password_hash TEXT    NOT NULL,
            name          TEXT    NOT NULL,
            bio           TEXT    NOT NULL DEFAULT '',
            skills        TEXT    NOT NULL DEFAULT '',
            role          TEXT    NOT NULL DEFAULT 'user',
            created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
        )
        SQL
    );

    // Миграция для БД, созданных до появления ролей пользователей.
    ensure_column($pdo, 'users', 'role', "TEXT NOT NULL DEFAULT 'user'");

    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        seed_users($pdo);
    }

    migrate_bughunter($pdo);

    if ((int) $pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn() === 0) {
        seed_projects($pdo);
    }

    // В демо-базе должен быть хотя бы один администратор (aslidin).
    if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() === 0) {
        $pdo->exec("UPDATE users SET role = 'admin' WHERE email = 'aslidin'");
    }
}

/**
 * Добавляет колонку, если её ещё нет в таблице (миграция SQLite).
 */
function ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);

    foreach ($columns as $info) {
        if (($info['name'] ?? '') === $column) {
            return;
        }
    }

    $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
}

/**
 * Таблицы BugHunter: projects (с миграцией owner_id) и bugs.
 */
function migrate_bughunter(PDO $pdo): void
{
    // Исходная таблица проектов существующей системы — без owner_id.
    $pdo->exec(
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS projects (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            name        TEXT    NOT NULL,
            description TEXT    NOT NULL DEFAULT '',
            created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
        )
        SQL
    );

    // Миграция из задания: ALTER TABLE projects ADD COLUMN owner_id ...
    ensure_column($pdo, 'projects', 'owner_id', 'INTEGER REFERENCES users(id)');

    // Ошибки проекта: используются для просмотра и запрета удаления (bugs > 0).
    $pdo->exec(
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS bugs (
            bug_id       INTEGER PRIMARY KEY AUTOINCREMENT,
            project_id   INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
            author_id    INTEGER REFERENCES users(id),
            assignee_id  INTEGER REFERENCES users(id),
            title        TEXT    NOT NULL,
            description  TEXT    NOT NULL DEFAULT '',
            severity     TEXT    NOT NULL DEFAULT 'Medium',
            priority     TEXT    NOT NULL DEFAULT 'Medium',
            status       TEXT    NOT NULL DEFAULT 'New',
            created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
            updated_at   TEXT    NOT NULL DEFAULT (datetime('now'))
        )
        SQL
    );

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_owner ON projects (owner_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_bugs_project ON bugs (project_id)');
}

function seed_users(PDO $pdo): void
{
    $demoUsers = [
        [
            'email'      => 'aslidin',
            'password'   => '123',
            'name'       => 'Иван Петров',
            'bio'        => "Студент 4 курса, специальность 09.02.07.\nПомогаю с PHP, базами данных и разбором лабораторных.",
            'skills'     => 'PHP, SQL, SQLite, HTML/CSS',
            'role'       => 'admin',
            'created_at' => '2025-09-01 09:00:00',
        ],
        [
            'email'      => 'maria.sokolova@college.ru',
            'password'   => 'student123',
            'name'       => 'Мария Соколова',
            'bio'        => 'Вёрстка и интерфейсы. Готовлю к защите проектов по веб-разработке.',
            'skills'     => 'JavaScript, вёрстка, Figma',
            'role'       => 'user',
            'created_at' => '2025-09-03 12:30:00',
        ],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO users (email, password_hash, name, bio, skills, role, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($demoUsers as $user) {
        $stmt->execute([
            $user['email'],
            password_hash($user['password'], PASSWORD_DEFAULT),
            $user['name'],
            $user['bio'],
            $user['skills'],
            $user['role'],
            $user['created_at'],
        ]);
    }
}

function seed_projects(PDO $pdo): void
{
    $users = [];

    foreach ($pdo->query('SELECT id, email FROM users') as $row) {
        $users[$row['email']] = (int) $row['id'];
    }

    if ($users === []) {
        return;
    }

    $adminId = $users['aslidin'] ?? (int) reset($users);
    $userId  = $users['maria.sokolova@college.ru'] ?? $adminId;

    $demoProjects = [
        [
            'name'        => 'Электронный журнал колледжа',
            'description' => "Ведение оценок, посещаемости и отчётов для преподавателей.\nПроект курирует учебная часть.",
            'created_at'  => '2026-11-10 09:00:00',
            'owner_id'    => $adminId,
        ],
        [
            'name'        => 'Портал абитуриента',
            'description' => 'Подача заявлений, приём документов и отслеживание статуса поступления.',
            'created_at'  => '2026-11-21 13:30:00',
            'owner_id'    => $userId,
        ],
        [
            'name'        => 'Сервис расписания звонков',
            'description' => 'Автоматическое оповещение групп о звонках и изменениях в расписании.',
            'created_at'  => '2026-12-03 11:15:00',
            'owner_id'    => $adminId,
        ],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO projects (name, description, created_at, owner_id)
         VALUES (:name, :description, :created_at, :owner_id)'
    );

    foreach ($demoProjects as $project) {
        $stmt->execute([
            ':name'        => $project['name'],
            ':description' => $project['description'],
            ':created_at'  => $project['created_at'],
            ':owner_id'    => $project['owner_id'],
        ]);
    }

    $projectIds = [];

    foreach ($pdo->query('SELECT id, name FROM projects') as $row) {
        $projectIds[$row['name']] = (int) $row['id'];
    }

    $demoBugs = [
        [
            'project'     => 'Электронный журнал колледжа',
            'title'       => 'Ошибка 500 при входе с пустым паролем',
            'description' => 'Сервер возвращает HTTP 500 вместо сообщения валидации.',
            'severity'    => 'Critical',
            'priority'    => 'High',
            'status'      => 'Assigned',
            'created_at'  => '2026-12-01 10:00:00',
        ],
        [
            'project'     => 'Электронный журнал колледжа',
            'title'       => 'Не сохраняются оценки за четверть',
            'description' => 'После нажатия «Сохранить» оценки пропадают после перезагрузки.',
            'severity'    => 'High',
            'priority'    => 'High',
            'status'      => 'In Progress',
            'created_at'  => '2026-12-05 14:20:00',
        ],
        [
            'project'     => 'Портал абитуриента',
            'title'       => 'Не отображается список специальностей',
            'description' => 'На главной странице пустой блок направлений подготовки.',
            'severity'    => 'Medium',
            'priority'    => 'Medium',
            'status'      => 'New',
            'created_at'  => '2026-12-10 09:40:00',
        ],
    ];

    $bugStmt = $pdo->prepare(
        'INSERT INTO bugs (project_id, author_id, title, description, severity, priority, status, created_at, updated_at)
         VALUES (:project_id, :author_id, :title, :description, :severity, :priority, :status, :created_at, :updated_at)'
    );

    foreach ($demoBugs as $bug) {
        if (!isset($projectIds[$bug['project']])) {
            continue;
        }

        $bugStmt->execute([
            ':project_id'  => $projectIds[$bug['project']],
            ':author_id'   => $adminId,
            ':title'       => $bug['title'],
            ':description' => $bug['description'],
            ':severity'    => $bug['severity'],
            ':priority'    => $bug['priority'],
            ':status'      => $bug['status'],
            ':created_at'  => $bug['created_at'],
            ':updated_at'  => $bug['created_at'],
        ]);
    }
}
