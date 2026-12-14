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
 * Схема базы и демонстрационные пользователи (только при пустой таблице).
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
            created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
        )
        SQL
    );

    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        return;
    }

    $demoUsers = [
        [
            'email'      => 'aslidin',
            'password'   => '123',
            'name'       => 'Иван Петров',
            'bio'        => "Студент 4 курса, специальность 09.02.07.\nПомогаю с PHP, базами данных и разбором лабораторных.",
            'skills'     => 'PHP, SQL, SQLite, HTML/CSS',
            'created_at' => '2025-09-01 09:00:00',
        ],
        [
            'email'      => 'maria.sokolova@college.ru',
            'password'   => 'student123',
            'name'       => 'Мария Соколова',
            'bio'        => 'Вёрстка и интерфейсы. Готовлю к защите проектов по веб-разработке.',
            'skills'     => 'JavaScript, вёрстка, Figma',
            'created_at' => '2025-09-03 12:30:00',
        ],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO users (email, password_hash, name, bio, skills, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    foreach ($demoUsers as $user) {
        $stmt->execute([
            $user['email'],
            password_hash($user['password'], PASSWORD_DEFAULT),
            $user['name'],
            $user['bio'],
            $user['skills'],
            $user['created_at'],
        ]);
    }
}
