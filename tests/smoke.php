<?php

declare(strict_types=1);

/**
 * Автотесты личного кабинета «Колледж.Банк».
 *
 * Запуск:  php tests/smoke.php
 *
 * Скрипт поднимает встроенный сервер PHP на отдельной временной базе
 * (переменная APP_DB_FILE), прогоняет сценарии из раздела «Тестирование»
 * и печатает таблицу результатов. Рабочая база data/app.sqlite не изменяется.
 */

const HOST = '127.0.0.1';

$root  = dirname(__DIR__);
$port  = null;
$base  = null;
$pdo   = null;
$cookieJar = [];
$results   = [];

/* ---------- Временная база ---------- */

$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_test_' . getmypid() . '.sqlite';

foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm'] as $file) {
    @unlink($file);
}

/* ---------- Свободный порт ---------- */

for ($candidate = 8099; $candidate < 8120; $candidate++) {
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

$logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'college_bank_test_server.log';
@unlink($logFile);

$env = getenv();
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

/* ---------- Мини-клиент HTTP с cookie ---------- */

function http(string $method, string $url, array $data = []): array
{
    global $cookieJar;

    $headers = ['Connection: close'];

    if ($cookieJar !== []) {
        $pairs = [];
        foreach ($cookieJar as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $http = [
        'method'          => $method,
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 10,
        'header'          => $headers,
    ];

    if ($method === 'POST') {
        $http['header'][]       = 'Content-Type: application/x-www-form-urlencoded';
        $http['content']        = http_build_query($data);
    }

    $body = @file_get_contents($url, false, stream_context_create(['http' => $http]));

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

            if ($value === '' || stripos($cookie, 'expires=Thu, 01 Jan 1970') !== false) {
                unset($cookieJar[$name]);
            } else {
                $cookieJar[$name] = $value;
            }
        }
    }

    return ['status' => $status, 'body' => (string) $body, 'location' => $location];
}

function csrf(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $match) === 1 ? $match[1] : '';
}

function check(string $name, bool $ok, string $details = ''): void
{
    global $results;

    $results[] = ['name' => $name, 'ok' => $ok];
    printf("%s %s%s\n", $ok ? '[ OK ]' : '[FAIL]', $name, ($ok || $details === '') ? '' : ' <- ' . $details);
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Сценарии ---------- */

// 1. Гость
$guest = http('GET', $base . '/profile.php');
check(
    'Без сессии: кабинет недоступен, редирект на login.php',
    $guest['status'] === 302 && str_contains((string) $guest['location'], 'login.php'),
    'status=' . $guest['status']
);

$loginPage = http('GET', $base . '/login.php');
$loginToken = csrf($loginPage['body']);
check('Страница входа открывается и содержит CSRF-токен', $loginPage['status'] === 200 && $loginToken !== '');

// 2. Неверный пароль
$badLogin = http('POST', $base . '/login.php', [
    'csrf_token' => $loginToken,
    'email'      => 'aslidin',
    'password'   => 'wrong-password',
]);
check(
    'Неверный пароль: вход отклонён без раскрытия причины',
    $badLogin['status'] === 200 && str_contains($badLogin['body'], 'Неверный логин или пароль')
);

// 3. Успешный вход
$goodLogin = http('POST', $base . '/login.php', [
    'csrf_token' => $loginToken,
    'email'      => ' Aslidin ',
    'password'   => '123',
]);
check(
    'Верный пароль: вход и редирект на profile.php',
    $goodLogin['status'] === 302 && str_contains((string) $goodLogin['location'], 'profile.php'),
    'status=' . $goodLogin['status']
);

// 4. Отображение профиля
$profile = http('GET', $base . '/profile.php');
check(
    'Профиль: имя, email, дата и навыки текущего пользователя',
    $profile['status'] === 200
        && str_contains($profile['body'], 'Иван Петров')
        && str_contains($profile['body'], 'aslidin')
        && str_contains($profile['body'], '01.09.2025')
        && str_contains($profile['body'], 'SQLite')
        && str_contains($profile['body'], 'HTML/CSS')
);

// 5. Форма редактирования
$edit = http('GET', $base . '/profile_edit.php');
$editToken = csrf($edit['body']);
check(
    'Форма редактирования заполнена текущими данными',
    $edit['status'] === 200
        && str_contains($edit['body'], 'value="Иван Петров"')
        && str_contains($edit['body'], 'name="csrf_token"'),
);
check(
    'В форме нет скрытого поля id',
    preg_match('/name="id"/', $edit['body']) !== 1
);

// 6. Сохранение
$newName = 'Иван Петров';
$save = http('POST', $base . '/profile_edit.php', [
    'csrf_token' => $editToken,
    'name'       => $newName,
    'bio'        => "Обновлённое описание профиля.\nВторая строка для проверки переноса.",
    'skills'     => ' php ,  sql ,, HTML ',
]);
check(
    'Сохранение: PDO UPDATE и редирект на profile.php (PRG)',
    $save['status'] === 302 && str_contains((string) $save['location'], 'profile.php'),
    'status=' . $save['status']
);

$pdo = new PDO('sqlite:' . $tmpDb, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$saved = $pdo->query('SELECT name, bio, skills FROM users WHERE id = 1')->fetch();
check('Навыки нормализованы при сохранении', $saved['skills'] === 'php, sql, HTML', (string) $saved['skills']);
check('Био сохранено с переносом строки', str_contains((string) $saved['bio'], "\n"));

$afterSave = http('GET', $base . '/profile.php');
check(
    'После сохранения профиль показывает новые данные',
    str_contains($afterSave['body'], 'Обновлённое описание профиля.')
        && str_contains($afterSave['body'], 'php')
);

// 7. Повторное открытие формы («F5»)
$editAgain = http('GET', $base . '/profile_edit.php');
check(
    'После F5 изменения остаются в форме и в БД',
    str_contains($editAgain['body'], 'Обновлённое описание профиля.')
        && str_contains($editAgain['body'], 'value="php, sql, HTML"')
);
$editToken = csrf($editAgain['body']);

// 8. Пустое имя
$empty = http('POST', $base . '/profile_edit.php', [
    'csrf_token' => $editToken,
    'name'       => '   ',
    'bio'        => 'Проверка пустого имени',
    'skills'     => 'PHP',
]);
check(
    'Пустое имя: 422 и сообщение об ошибке',
    $empty['status'] === 422 && str_contains($empty['body'], 'Имя обязательно для заполнения'),
    'status=' . $empty['status']
);
check('После ошибки введённые данные не теряются', str_contains($empty['body'], 'value="PHP"'));

// 9. Слишком длинное имя
$longName = http('POST', $base . '/profile_edit.php', [
    'csrf_token' => $editToken,
    'name'       => str_repeat('я', 101),
    'bio'        => '',
    'skills'     => '',
]);
check(
    'Имя длиннее 100 символов: 422 и сообщение о длине',
    $longName['status'] === 422 && str_contains($longName['body'], 'от 2 до 100 символов'),
    'status=' . $longName['status']
);

// 10. POST без CSRF-токена
$noCsrf = http('POST', $base . '/profile_edit.php', [
    'name'   => 'Взлом',
    'bio'    => '',
    'skills' => '',
]);
check('POST без CSRF-токена: 400', $noCsrf['status'] === 400, 'status=' . $noCsrf['status']);

// 11. XSS в name и bio
$editToken = csrf(http('GET', $base . '/profile_edit.php')['body']);
$saveXss = http('POST', $base . '/profile_edit.php', [
    'csrf_token' => $editToken,
    'name'       => '<b>Иван</b>',
    'bio'        => '<script>alert("xss")</script>',
    'skills'     => 'PHP',
]);
$xssProfile = http('GET', $base . '/profile.php');
check(
    'XSS в bio выводится как текст, а не как код',
    str_contains($xssProfile['body'], '&lt;script&gt;alert')
        && !str_contains($xssProfile['body'], '<script>alert')
);
check(
    'XSS в name экранирован',
    str_contains($xssProfile['body'], '&lt;b&gt;Иван&lt;/b&gt;')
        && !str_contains($xssProfile['body'], '<b>Иван</b>')
);

// 12. Подмена чужого id
$editToken = csrf(http('GET', $base . '/profile_edit.php')['body']);
$foreign = http('POST', $base . '/profile_edit.php', [
    'csrf_token' => $editToken,
    'id'         => '2', // чужой идентификатор в теле запроса
    'name'       => 'Подмена',
    'bio'        => 'Попытка изменить чужой профиль',
    'skills'     => 'PHP',
]);
check('POST с чужим id: запрос обработан без ошибки', $foreign['status'] === 302);

$userOne = $pdo->query('SELECT name FROM users WHERE id = 1')->fetch();
$userTwo = $pdo->query('SELECT name, bio FROM users WHERE id = 2')->fetch();
check('Обновлён только свой профиль (id=1)', $userOne['name'] === 'Подмена', (string) $userOne['name']);
check(
    'Профиль пользователя id=2 не изменён',
    $userTwo['name'] === 'Мария Соколова' && !str_contains((string) $userTwo['bio'], 'чужой'),
    (string) $userTwo['name']
);

// 13. Выход
$getLogout = http('GET', $base . '/logout.php');
check(
    'GET logout не выполняет выход',
    $getLogout['status'] === 302 && str_contains((string) $getLogout['location'], 'profile.php')
);

$profilePage = http('GET', $base . '/profile.php');
$logoutToken = csrf($profilePage['body']);
$logout = http('POST', $base . '/logout.php', ['csrf_token' => $logoutToken]);
check(
    'POST logout: выход и редирект на login.php',
    $logout['status'] === 302 && str_contains((string) $logout['location'], 'login.php'),
    'status=' . $logout['status']
);

$loginAfterLogout = http('GET', $base . '/login.php');
check(
    'После выхода показывается сообщение о выходе',
    $loginAfterLogout['status'] === 200
        && str_contains($loginAfterLogout['body'], 'Вы вышли из личного кабинета')
);

$afterLogout = http('GET', $base . '/profile.php');
check(
    'После выхода кабинет снова недоступен',
    $afterLogout['status'] === 302 && str_contains((string) $afterLogout['location'], 'login.php')
);

/* ---------- Итоги ---------- */

$passed = count(array_filter($results, static fn (array $row): bool => $row['ok']));
$total  = count($results);

echo "\n";
printf("Пройдено: %d из %d\n", $passed, $total);

if ($passed !== $total) {
    echo "Лог сервера: {$logFile}\n";
}

proc_terminate($server);
proc_close($server);

foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm'] as $file) {
    @unlink($file);
}

exit($passed === $total ? 0 : 1);
