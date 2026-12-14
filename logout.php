<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

start_session();

// Выход выполняется только осознанным POST-запросом с CSRF-токеном.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf_token'] ?? null)) {
    redirect(current_user_id() === null ? 'login.php' : 'profile.php');
}

// Полностью очищаем данные сессии и выдаём новый идентификатор:
// старый файл сессии удаляется, cookie фиксации сессии больше не действует.
$_SESSION = [];
session_regenerate_id(true);

flash('success', 'Вы вышли из личного кабинета.');
redirect('login.php');
