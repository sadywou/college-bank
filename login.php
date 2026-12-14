<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

start_session();

if (current_user_id() !== null) {
    redirect('profile.php');
}

$email  = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $errors[] = 'Заполните логин и пароль.';
    } else {
        $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([mb_strtolower($email)]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, $user['password_hash'])) {
            // Одинаковый ответ для «нет такого пользователя» и «неверный пароль».
            $errors[] = 'Неверный логин или пароль.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int) $user['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            flash('success', 'Вы вошли в личный кабинет.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'Вход';
$bodyClass = 'is-auth';

require __DIR__ . '/partials/header.php';
?>
<div class="panel auth-card">
    <span class="eyebrow">Вход</span>
    <h1 class="auth-card__title">С возвращением</h1>
    <p class="auth-card__text muted">Введите данные студента, чтобы открыть личный кабинет.</p>

    <?php if ($errors): ?>
        <div class="flash flash--err" role="alert">
            <?php foreach ($errors as $error): ?>
                <span><?= e($error) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field">
            <label for="email">Email или логин</label>
            <input id="email" name="email" type="text" autocomplete="username"
                   value="<?= e($email) ?>" placeholder="aslidin" required>
        </div>

        <div class="field">
            <label for="password">Пароль</label>
            <input id="password" name="password" type="password" autocomplete="current-password"
                   placeholder="Введите пароль" required>
        </div>

        <button class="btn btn--primary btn--block" type="submit">Войти в кабинет</button>
    </form>

    <div class="demo">
        <span class="demo__title">Демо-доступ</span>
        <code>aslidin</code> / <code>123</code>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
