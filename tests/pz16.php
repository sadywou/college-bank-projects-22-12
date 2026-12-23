<?php

declare(strict_types=1);

/**
 * Автотесты CRUD-модуля проектов BugHunter (ПЗ №16).
 *
 * Запуск:  php tests/pz16.php
 *
 * Поднимает встроенный сервер PHP на временной базе (APP_DB_FILE) и проверяет:
 * миграцию owner_id, чтение/создание/редактирование/удаление проектов,
 * разграничение прав (владелец / администратор / чужой пользователь),
 * CSRF, серверную валидацию, XSS, SQL-инъекции и запрет удаления при bugs > 0.
 * Рабочая база data/app.sqlite не изменяется.
 */

const HOST = '127.0.0.1';

$root      = dirname(__DIR__);
$tmpDb     = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_pz16_test_' . getmypid() . '.sqlite';
$logFile   = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_pz16_server_' . getmypid() . '.log';
$cookieJar = [];
$results   = [];

foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm'] as $file) {
    @unlink($file);
}

/* ---------- Свободный порт ---------- */

$port = null;

for ($candidate = 8141; $candidate < 8170; $candidate++) {
    $socket = @fsockopen(HOST, $candidate, $errno, $errstr, 0.2);

    if ($socket === false) {
        $port = $candidate;
        break;
    }

    fclose($socket);
}

if ($port === null) {
    fwrite(STDERR, "Не удалось найти свободный порт.\n");
    exit(1);
}

$base = 'http://' . HOST . ':' . $port;

/* ---------- Запуск сервера ---------- */

@unlink($logFile);

$env                = getenv();
$env['APP_DB_FILE'] = $tmpDb;

$server = proc_open(
    [PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=E_ALL', '-S', HOST . ':' . $port, '-t', '.'],
    [
        0 => ['pipe', 'r'],
        1 => ['file', $logFile, 'a'],
        2 => ['file', $logFile, 'a'],
    ],
    $pipes,
    $root,
    $env
);

if (!is_resource($server)) {
    fwrite(STDERR, "Не удалось запустить встроенный сервер PHP.\n");
    exit(1);
}

$ready = false;

for ($attempt = 0; $attempt < 100; $attempt++) {
    $socket = @fsockopen(HOST, $port, $errno, $errstr, 0.2);

    if ($socket !== false) {
        fclose($socket);
        $ready = true;
        break;
    }

    usleep(100_000);
}

if (!$ready) {
    proc_terminate($server);
    fwrite(STDERR, "Сервер не ответил на порту {$port}.\n");
    exit(1);
}

/* ---------- HTTP-клиент с cookie ---------- */

function http(string $method, string $url, array $data = []): array
{
    global $cookieJar;

    $headers = ['Connection: close'];

    foreach ($cookieJar as $name => $value) {
        $headers[] = 'Cookie: ' . $name . '=' . $value;
    }

    $request = [
        'method'          => $method,
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 10,
        'header'          => $headers,
    ];

    if ($method === 'POST') {
        $request['header'][] = 'Content-Type: application/x-www-form-urlencoded';
        $request['content']  = http_build_query($data);
    }

    $body     = @file_get_contents($url, false, stream_context_create(['http' => $request]));
    $status   = 0;
    $location = null;

    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match) === 1) {
            $status   = (int) $match[1];
            $location = null;
            continue;
        }

        if (stripos($line, 'Location:') === 0) {
            $location = trim(substr($line, 9));
            continue;
        }

        if (stripos($line, 'Set-Cookie:') === 0) {
            $cookie = trim(substr($line, 11));
            [$pair] = explode(';', $cookie, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if ($value === '') {
                unset($cookieJar[$name]);
            } else {
                $cookieJar[$name] = $value;
            }
        }
    }

    return [
        'status'   => $status,
        'body'     => (string) $body,
        'location' => $location,
    ];
}

function csrf(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $match) === 1 ? $match[1] : '';
}

function check(string $name, bool $ok, string $details = ''): void
{
    global $results;

    $results[] = $ok;
    printf("%s %s%s\n", $ok ? '[ OK ]' : '[FAIL]', $name, ($ok || $details === '') ? '' : ' <- ' . $details);
}

function login(string $base, string $login, string $password): array
{
    global $cookieJar;

    $cookieJar = [];

    $page  = http('GET', $base . '/login.php');
    $token = csrf($page['body']);

    return http('POST', $base . '/login.php', [
        'csrf_token' => $token,
        'email'      => $login,
        'password'   => $password,
    ]);
}

function url_for(string $base, ?string $location): string
{
    $location = (string) $location;

    if (str_starts_with($location, 'http://') || str_starts_with($location, 'https://')) {
        return $location;
    }

    return $base . '/' . ltrim($location, '/');
}

/* ---------- Сценарии ---------- */

/* 1. Гость не имеет доступа к модулю проектов */

$guestPages = [
    '/projects.php',
    '/project_create.php',
    '/project_view.php?id=1',
    '/project_edit.php?id=1',
];

$guestOk = true;

foreach ($guestPages as $path) {
    $response = http('GET', $base . $path);

    if ($response['status'] !== 302 || !str_contains((string) $response['location'], 'login.php')) {
        $guestOk = false;
    }
}

check('Гость: все страницы проектов перенаправляют на login.php', $guestOk);

$guestDelete = http('POST', $base . '/project_delete.php', ['id' => '1']);
check(
    'Гость: POST удаления недоступен без авторизации',
    $guestDelete['status'] === 302 && str_contains((string) $guestDelete['location'], 'login.php'),
    'status=' . $guestDelete['status']
);

/* 2. Вход администратором */

$login = login($base, 'aslidin', '123');
check(
    'Вход администратора aslidin выполнен',
    $login['status'] === 302 && str_contains((string) $login['location'], 'profile.php'),
    'status=' . $login['status']
);

/* 3. Миграция и схема БД */

$pdo = new PDO('sqlite:' . $tmpDb, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$projectColumns = array_column($pdo->query('PRAGMA table_info(projects)')->fetchAll(), 'name');
$userColumns    = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');

check(
    'Миграция: таблица projects содержит id, name, description, created_at, owner_id',
    $projectColumns === ['id', 'name', 'description', 'created_at', 'owner_id'],
    implode(', ', $projectColumns)
);
check(
    'Миграция: у пользователей появилась колонка role (aslidin — admin, Мария — user)',
    in_array('role', $userColumns, true)
        && $pdo->query("SELECT role FROM users WHERE email = 'aslidin'")->fetchColumn() === 'admin'
        && $pdo->query("SELECT role FROM users WHERE email = 'maria.sokolova@college.ru'")->fetchColumn() === 'user'
);

/* 4. Список проектов */

$list = http('GET', $base . '/projects.php');
$html = $list['body'];

check('Список проектов открывается (HTTP 200)', $list['status'] === 200, 'status=' . $list['status']);
check(
    'В списке нет ошибок PHP и активен пункт меню «Проекты · ПЗ №16»',
    preg_match('~Fatal error|Warning:|Notice:|Deprecated:|Parse error~i', $html) !== 1
        && str_contains($html, 'href="projects.php" aria-current="page"')
        && str_contains($html, 'Проекты · ПЗ №16')
);
check(
    'Список показывает проекты, их авторов (логины users) и даты создания',
    str_contains($html, 'Электронный журнал колледжа')
        && str_contains($html, 'Портал абитуриента')
        && str_contains($html, 'Сервис расписания звонков')
        && str_contains($html, 'aslidin')
        && str_contains($html, 'maria.sokolova@college.ru')
        && str_contains($html, '10.11.2026')
        && str_contains($html, '21.11.2026')
);
check(
    'Список содержит действия «Открыть», «Изменить», «Удалить» для администратора',
    substr_count($html, '>Открыть<') === 3
        && substr_count($html, '>Изменить<') === 3
        && substr_count($html, '>Удалить<') === 3
        && str_contains($html, 'action="project_delete.php"')
);

/* 5. Просмотр проекта */

$view = http('GET', $base . '/project_view.php?id=1');
$viewHtml = $view['body'];

check('Просмотр проекта открывается (HTTP 200)', $view['status'] === 200, 'status=' . $view['status']);
check(
    'Карточка проекта: название, описание, автор, дата и связанные ошибки',
    str_contains($viewHtml, 'Электронный журнал колледжа')
        && str_contains($viewHtml, 'Ведение оценок, посещаемости и отчётов для преподавателей.')
        && str_contains($viewHtml, 'aslidin')
        && str_contains($viewHtml, '10.11.2026')
        && str_contains($viewHtml, 'Ошибка 500 при входе с пустым паролем')
        && str_contains($viewHtml, 'Не сохраняются оценки за четверть')
);
check(
    'Проект с ошибками: удаление заблокировано с понятным сообщением',
    str_contains($viewHtml, 'Удаление запрещено: к проекту привязаны ошибки')
        && str_contains($viewHtml, 'disabled')
);

$viewFree = http('GET', $base . '/project_view.php?id=3');
check(
    'Проект без ошибок: кнопка удаления активна',
    str_contains($viewFree['body'], 'action="project_delete.php"')
        && str_contains($viewFree['body'], 'проект можно удалить')
);

$badId = http('GET', $base . '/project_view.php?id=99999');
$badId2 = http('GET', $base . '/project_view.php?id=abc');
$badId3 = http('GET', $base . '/project_view.php?id=1%20OR%201=1');
check(
    'Некорректный или отсутствующий ID: 404',
    $badId['status'] === 404 && $badId2['status'] === 404 && $badId3['status'] === 404,
    'statuses=' . $badId['status'] . ',' . $badId2['status'] . ',' . $badId3['status']
);

/* 6. Создание: валидация и CSRF */

$form = http('GET', $base . '/project_create.php');
$formToken = csrf($form['body']);
check(
    'Форма создания проекта открывается и содержит CSRF-токен',
    $form['status'] === 200 && $formToken !== '' && str_contains($form['body'], 'name="name"')
);

$noCsrf = http('POST', $base . '/project_create.php', ['name' => 'Без токена']);
check('Создание без CSRF-токена: 400', $noCsrf['status'] === 400, 'status=' . $noCsrf['status']);

$emptyName = http('POST', $base . '/project_create.php', [
    'csrf_token'  => $formToken,
    'name'        => '   ',
    'description' => 'Описание без названия',
]);
check(
    'Пустое название: 422 и сообщение «Введите название проекта»',
    $emptyName['status'] === 422
        && str_contains($emptyName['body'], 'Введите название проекта')
        && str_contains($emptyName['body'], 'Описание без названия'),
    'status=' . $emptyName['status']
);

$shortName = http('POST', $base . '/project_create.php', [
    'csrf_token' => $formToken,
    'name'       => 'A',
]);
check(
    'Слишком короткое название: 422 и сообщение о минимуме 2 символов',
    $shortName['status'] === 422 && str_contains($shortName['body'], 'минимум 2 символа'),
    'status=' . $shortName['status']
);

$longName = http('POST', $base . '/project_create.php', [
    'csrf_token' => $formToken,
    'name'       => str_repeat('П', 151),
]);
check(
    'Слишком длинное название: 422 и сообщение о 150 символах',
    $longName['status'] === 422 && str_contains($longName['body'], '150 символов'),
    'status=' . $longName['status']
);

$countBefore = (int) $pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
check('После ошибок валидации новые записи не созданы', $countBefore === 3, 'count=' . $countBefore);

/* 7. Корректное создание: owner_id из сессии, подмена игнорируется */

$formToken = csrf(http('GET', $base . '/project_create.php')['body']);

$create = http('POST', $base . '/project_create.php', [
    'csrf_token'  => $formToken,
    'name'        => '  Система тестирования API  ',
    'description' => "Проверка REST-эндпоинтов.\nВторая строка описания.",
    'owner_id'    => '2', // попытка подменить автора
    'user_id'     => '2',
]);
check(
    'Создание проекта: 302 и редирект на карточку (PRG)',
    $create['status'] === 302 && str_contains((string) $create['location'], 'project_view.php?id='),
    'status=' . $create['status']
);

$createdId = (int) preg_replace('/\D+/', '', (string) $create['location']);
$created   = $pdo->query('SELECT * FROM projects WHERE id = ' . $createdId)->fetch();

check(
    'Проект сохранён в SQLite: имя обрезано, автор — aslidin (owner_id=1), а не подменённый id=2',
    $created !== false
        && $created['name'] === 'Система тестирования API'
        && str_contains((string) $created['description'], 'REST-эндпоинтов')
        && (int) $created['owner_id'] === 1
        && trim((string) $created['created_at']) !== '',
    $created === false ? 'запись не найдена' : 'owner_id=' . $created['owner_id']
);

$createdView = http('GET', $base . '/project_view.php?id=' . $createdId);
check(
    'После создания показывается сообщение об успехе и данные проекта',
    str_contains($createdView['body'], 'Проект «Система тестирования API» создан.')
        && str_contains($createdView['body'], 'Проверка REST-эндпоинтов.')
        && str_contains($createdView['body'], 'Вторая строка описания.')
);

/* 8. Редактирование своего проекта */

$editForm = http('GET', $base . '/project_edit.php?id=' . $createdId);
check(
    'Форма редактирования заполнена текущими значениями',
    $editForm['status'] === 200
        && str_contains($editForm['body'], 'value="Система тестирования API"')
        && str_contains($editForm['body'], 'Проверка REST-эндпоинтов.')
);

$editToken = csrf($editForm['body']);

$badEdit = http('POST', $base . '/project_edit.php?id=' . $createdId, [
    'csrf_token' => $editToken,
    'name'       => '',
    'description' => 'Не должно сохраниться',
]);
check(
    'Редактирование с пустым названием: 422',
    $badEdit['status'] === 422 && str_contains($badEdit['body'], 'Введите название проекта'),
    'status=' . $badEdit['status']
);

$noCsrfEdit = http('POST', $base . '/project_edit.php?id=' . $createdId, [
    'name' => 'Взлом через CSRF',
]);
check('Редактирование без CSRF-токена: 400', $noCsrfEdit['status'] === 400, 'status=' . $noCsrfEdit['status']);

$edit = http('POST', $base . '/project_edit.php?id=' . $createdId, [
    'csrf_token'  => $editToken,
    'name'        => 'Система тестирования API v2',
    'description' => 'Обновлённое описание проекта.',
    'owner_id'    => '2', // смена автора через форму не предусмотрена
]);
check(
    'Редактирование своего проекта: 302 и редирект на карточку',
    $edit['status'] === 302 && str_contains((string) $edit['location'], 'project_view.php?id=' . $createdId),
    'status=' . $edit['status']
);

$edited = $pdo->query('SELECT * FROM projects WHERE id = ' . $createdId)->fetch();
check(
    'UPDATE сохранён: новое название и описание, автор и дата создания не изменились',
    $edited['name'] === 'Система тестирования API v2'
        && $edited['description'] === 'Обновлённое описание проекта.'
        && (int) $edited['owner_id'] === 1
        && $edited['created_at'] === $created['created_at']
);

$editedView = http('GET', $base . '/project_view.php?id=' . $createdId);
check(
    'После сохранения показывается сообщение об успехе',
    str_contains($editedView['body'], 'Проект «Система тестирования API v2» обновлён.')
        && str_contains($editedView['body'], 'Обновлённое описание проекта.')
);

$editMissing = http('GET', $base . '/project_edit.php?id=99999');
check('Редактирование несуществующего проекта: 404', $editMissing['status'] === 404, 'status=' . $editMissing['status']);

/* 9. XSS и SQL-инъекции через поля проекта */

$xssForm = csrf(http('GET', $base . '/project_create.php')['body']);
$xssCreate = http('POST', $base . '/project_create.php', [
    'csrf_token'  => $xssForm,
    'name'        => '<script>alert("xss")</script> Проект',
    'description' => '<b>жирный</b> & "кавычки"',
]);
$xssId = (int) preg_replace('/\D+/', '', (string) $xssCreate['location']);
$xssView = http('GET', $base . '/project_view.php?id=' . $xssId);
$xssList = http('GET', $base . '/projects.php');

check(
    'XSS: название и описание экранированы в карточке, списке и flash-сообщении',
    $xssCreate['status'] === 302
        && str_contains($xssView['body'], '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
        && str_contains($xssView['body'], '&lt;b&gt;жирный&lt;/b&gt;')
        && str_contains($xssList['body'], '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
        && !str_contains($xssView['body'], '<script>alert("xss")</script>')
        && !str_contains($xssList['body'], '<script>alert("xss")</script>')
);

$sqliForm = csrf(http('GET', $base . '/project_create.php')['body']);
$sqliName = "Тест'); DROP TABLE projects;--";
$sqliCreate = http('POST', $base . '/project_create.php', [
    'csrf_token'  => $sqliForm,
    'name'        => $sqliName,
    'description' => "1' OR '1'='1",
]);
$sqliId = (int) preg_replace('/\D+/', '', (string) $sqliCreate['location']);
$sqliRow = $pdo->query('SELECT name, description FROM projects WHERE id = ' . $sqliId)->fetch();
$projectsStillThere = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'projects'")->fetchColumn();

check(
    'SQL-инъекция в названии и описании сохранена как текст, таблица projects не повреждена',
    $sqliCreate['status'] === 302
        && $sqliRow !== false
        && $sqliRow['name'] === $sqliName
        && $sqliRow['description'] === "1' OR '1'='1"
        && $projectsStillThere === 1
);

/* 10. Удаление: только POST + CSRF, запрет при связанных ошибках */

$getDelete = http('GET', $base . '/project_delete.php?id=' . $sqliId);
$stillExistsAfterGet = (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = ' . $sqliId)->fetchColumn();
check(
    'Удаление через GET отклонено (405), запись сохранена',
    $getDelete['status'] === 405 && $stillExistsAfterGet === 1,
    'status=' . $getDelete['status']
);

$postNoCsrf = http('POST', $base . '/project_delete.php', ['id' => (string) $sqliId]);
$stillExistsAfterNoCsrf = (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = ' . $sqliId)->fetchColumn();
check(
    'Удаление без CSRF-токена отклонено (400), запись сохранена',
    $postNoCsrf['status'] === 400 && $stillExistsAfterNoCsrf === 1,
    'status=' . $postNoCsrf['status']
);

$deleteToken = csrf(http('GET', $base . '/project_view.php?id=' . $sqliId)['body']);

$deleteBugs = http('POST', $base . '/project_delete.php', [
    'csrf_token' => $deleteToken,
    'id'         => '1',
]);
check(
    'Удаление проекта с ошибками (bugs > 0) запрещено: редирект с ошибкой',
    $deleteBugs['status'] === 302
        && str_contains((string) $deleteBugs['location'], 'project_view.php?id=1'),
    'status=' . $deleteBugs['status']
);

$bugsProjectExists = (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = 1')->fetchColumn();
$bugsStillThere    = (int) $pdo->query('SELECT COUNT(*) FROM bugs WHERE project_id = 1')->fetchColumn();
$afterBlocked      = http('GET', $base . '/project_view.php?id=1');

check(
    'Проект с ошибками остался в БД, показано сообщение «Удаление запрещено»',
    $bugsProjectExists === 1
        && $bugsStillThere === 2
        && str_contains($afterBlocked['body'], 'Удаление запрещено: к проекту привязаны ошибки (bugs).')
);

$delete = http('POST', $base . '/project_delete.php', [
    'csrf_token' => $deleteToken,
    'id'         => (string) $sqliId,
]);
check(
    'Успешное удаление проекта без ошибок: 302 на список проектов',
    $delete['status'] === 302 && str_contains((string) $delete['location'], 'projects.php'),
    'status=' . $delete['status']
);

$deletedRow = $pdo->query('SELECT COUNT(*) FROM projects WHERE id = ' . $sqliId)->fetchColumn();
$afterDelete = http('GET', $base . '/projects.php');
$tableIntact = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'projects'")->fetchColumn();
check(
    'Проект удалён из SQLite, в списке показано сообщение об успехе, таблица projects цела',
    (int) $deletedRow === 0
        && $tableIntact === 1
        && str_contains($afterDelete['body'], 'удалён.')
        && str_contains($afterDelete['body'], 'flash flash--ok')
);

/* 11. Разграничение прав: пользователь Мария (role = user) */

$loginMaria = login($base, 'maria.sokolova@college.ru', 'student123');
check(
    'Вход обычного пользователя Марии выполнен',
    $loginMaria['status'] === 302 && str_contains((string) $loginMaria['location'], 'profile.php'),
    'status=' . $loginMaria['status']
);

$mariaList = http('GET', $base . '/projects.php');
$mariaToken = csrf($mariaList['body']);
check(
    'Обычный пользователь видит список, но кнопки изменения/удаления только у своих проектов',
    $mariaList['status'] === 200
        && substr_count($mariaList['body'], '>Изменить<') === 1 // только «Портал абитуриента» (id=2)
        && substr_count($mariaList['body'], '>Удалить<') === 1
);

$mariaForeignView = http('GET', $base . '/project_view.php?id=1');
check(
    'Чужой проект: в карточке нет кнопок редактирования и удаления',
    $mariaForeignView['status'] === 200
        && !str_contains($mariaForeignView['body'], 'project_edit.php?id=1')
        && !str_contains($mariaForeignView['body'], 'action="project_delete.php"')
        && str_contains($mariaForeignView['body'], 'Редактирование и удаление доступно только владельцу проекта или администратору.')
);

$mariaForeignEditGet = http('GET', $base . '/project_edit.php?id=1');
check(
    'Чужой проект: GET редактирования отклонён (403)',
    $mariaForeignEditGet['status'] === 403 && str_contains($mariaForeignEditGet['body'], 'Доступ запрещён'),
    'status=' . $mariaForeignEditGet['status']
);

$mariaForeignEditPost = http('POST', $base . '/project_edit.php?id=1', [
    'csrf_token'  => $mariaToken,
    'name'        => 'Захват чужого проекта',
    'description' => 'Попытка изменения',
]);
$foreignNameAfter = $pdo->query('SELECT name FROM projects WHERE id = 1')->fetchColumn();
check(
    'Чужой проект: POST редактирования отклонён (403), данные не изменены',
    $mariaForeignEditPost['status'] === 403
        && $foreignNameAfter === 'Электронный журнал колледжа'
        && $foreignNameAfter !== 'Захват чужого проекта',
    'status=' . $mariaForeignEditPost['status']
);

$mariaForeignDelete = http('POST', $base . '/project_delete.php', [
    'csrf_token' => $mariaToken,
    'id'         => '3',
]);
$foreignProject3 = (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = 3')->fetchColumn();
check(
    'Чужой проект без ошибок: удаление отклонено (403), запись сохранена',
    $mariaForeignDelete['status'] === 403 && $foreignProject3 === 1,
    'status=' . $mariaForeignDelete['status']
);

/* 12. Свой проект Марии: редактирование и удаление разрешены */

$mariaOwnEdit = http('GET', $base . '/project_edit.php?id=2');
$mariaOwnToken = csrf($mariaOwnEdit['body']);
check(
    'Свой проект: форма редактирования доступна владельцу',
    $mariaOwnEdit['status'] === 200 && str_contains($mariaOwnEdit['body'], 'value="Портал абитуриента"')
);

$mariaEditPost = http('POST', $base . '/project_edit.php?id=2', [
    'csrf_token'  => $mariaOwnToken,
    'name'        => 'Портал абитуриента (обновлён)',
    'description' => 'Новое описание от владельца.',
]);
$mariaEdited = $pdo->query('SELECT name, description, owner_id FROM projects WHERE id = 2')->fetch();
check(
    'Свой проект: владелец успешно изменил название и описание',
    $mariaEditPost['status'] === 302
        && $mariaEdited['name'] === 'Портал абитуриента (обновлён)'
        && $mariaEdited['description'] === 'Новое описание от владельца.'
        && (int) $mariaEdited['owner_id'] === 2
);

$mariaCreateForm = csrf(http('GET', $base . '/project_create.php')['body']);
$mariaCreate = http('POST', $base . '/project_create.php', [
    'csrf_token'  => $mariaCreateForm,
    'name'        => 'Учебный проект Марии',
    'description' => 'Будет удалён владельцем.',
]);
$mariaCreatedId = (int) preg_replace('/\D+/', '', (string) $mariaCreate['location']);
$mariaCreated = $pdo->query('SELECT owner_id FROM projects WHERE id = ' . $mariaCreatedId)->fetch();
check(
    'Создание проекта пользователем: owner_id = 2 (id из сессии)',
    $mariaCreate['status'] === 302 && (int) $mariaCreated['owner_id'] === 2,
    'owner_id=' . ($mariaCreated['owner_id'] ?? 'null')
);

$mariaDelete = http('POST', $base . '/project_delete.php', [
    'csrf_token' => $mariaOwnToken,
    'id'         => (string) $mariaCreatedId,
]);
$mariaDeleted = (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = ' . $mariaCreatedId)->fetchColumn();
check(
    'Свой проект без ошибок: владелец успешно удалил запись',
    $mariaDelete['status'] === 302
        && str_contains((string) $mariaDelete['location'], 'projects.php')
        && $mariaDeleted === 0,
    'status=' . $mariaDelete['status']
);

/* 13. Администратор может редактировать и удалять чужие проекты */

$loginAdmin = login($base, 'aslidin', '123');
check('Повторный вход администратора выполнен', $loginAdmin['status'] === 302);

$adminEditMaria = http('GET', $base . '/project_edit.php?id=2');
$adminToken = csrf($adminEditMaria['body']);
check(
    'Администратор открывает форму редактирования чужого проекта',
    $adminEditMaria['status'] === 200 && str_contains($adminEditMaria['body'], 'Портал абитуриента (обновлён)')
);

$adminSave = http('POST', $base . '/project_edit.php?id=2', [
    'csrf_token'  => $adminToken,
    'name'        => 'Портал абитуриента',
    'description' => 'Возвращено администратором.',
]);
check(
    'Администратор изменил чужой проект (302)',
    $adminSave['status'] === 302
        && $pdo->query('SELECT name FROM projects WHERE id = 2')->fetchColumn() === 'Портал абитуриента'
);

$adminDeleteOwn = http('POST', $base . '/project_delete.php', [
    'csrf_token' => $adminToken,
    'id'         => '3',
]);
check(
    'Администратор удалил проект без ошибок (302), запись удалена',
    $adminDeleteOwn['status'] === 302
        && (int) $pdo->query('SELECT COUNT(*) FROM projects WHERE id = 3')->fetchColumn() === 0
);

/* ---------- Итоги ---------- */

$log = is_file($logFile) ? (string) file_get_contents($logFile) : '';
check(
    'В логе сервера нет ошибок PHP',
    preg_match('~Fatal error|Warning:|Notice:|Deprecated:|Parse error~i', $log) !== 1,
    trim($log)
);

$passed = count(array_filter($results));
$total  = count($results);

echo PHP_EOL . sprintf('Пройдено: %d из %d', $passed, $total) . PHP_EOL;

proc_terminate($server);
proc_close($server);

foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $logFile] as $file) {
    @unlink($file);
}

exit($passed === $total ? 0 : 1);
