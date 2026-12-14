<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$userId = require_login();
$user   = find_user($userId);

if ($user === null) {
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

$errors = [];
$form   = [
    'name'   => $user['name'],
    'bio'    => $user['bio'],
    'skills' => $user['skills'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Никаких id из формы: изменять можно только свой профиль.
    $form['name']   = trim((string) ($_POST['name'] ?? ''));
    $form['bio']    = trim((string) ($_POST['bio'] ?? ''));
    $form['skills'] = trim((string) ($_POST['skills'] ?? ''));

    // --- Серверная валидация ---
    if ($form['name'] === '') {
        $errors['name'] = 'Имя обязательно для заполнения.';
    } elseif (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 100) {
        $errors['name'] = 'Имя должно содержать от 2 до 100 символов.';
    } elseif (preg_match('/[\x00-\x1F\x7F]/u', $form['name']) === 1) {
        $errors['name'] = 'Имя содержит недопустимые символы.';
    }

    if (mb_strlen($form['bio']) > 1000) {
        $errors['bio'] = 'Раздел «О себе» — не более 1000 символов.';
    }

    if (mb_strlen($form['skills']) > 255) {
        $errors['skills'] = 'Список навыков — не более 255 символов.';
    }

    if (!$errors) {
        $skills = implode(', ', split_skills($form['skills']));

        // WHERE id = ? — идентификатор берётся ТОЛЬКО из сессии ($userId).
        $stmt = db()->prepare(
            'UPDATE users
                SET name = ?, bio = ?, skills = ?
              WHERE id = ?'
        );
        $stmt->execute([$form['name'], $form['bio'], $skills, $userId]);

        flash('success', 'Профиль сохранён.');
        redirect('profile.php'); // PRG: F5 не отправляет форму повторно
    }

    http_response_code(422);
}

$pageTitle = 'Редактирование профиля';
$activeNav = 'edit';

require __DIR__ . '/partials/header.php';
?>
<header class="page-head">
    <span class="eyebrow">Профиль &middot; редактирование</span>
    <h1>Изменить данные</h1>
    <p>Обновляются имя, описание и навыки. Запись выполняется по ID из сессии.</p>
</header>

<div class="form-layout">
    <form class="panel form" method="post" action="profile_edit.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <!-- Скрытого поля id здесь нет намеренно: чужой ID подменить нельзя. -->

        <?php if ($errors): ?>
            <div class="flash flash--err" role="alert">
                <span>Проверьте отмеченные поля и отправьте форму снова.</span>
            </div>
        <?php endif; ?>

        <div class="field<?= isset($errors['name']) ? ' field--invalid' : '' ?>">
            <label for="name">Имя <span class="req">*</span></label>
            <input id="name" name="name" type="text" maxlength="100" required
                   value="<?= e($form['name']) ?>"
                   aria-describedby="name-hint<?= isset($errors['name']) ? ' name-error' : '' ?>"
                   <?= isset($errors['name']) ? 'aria-invalid="true"' : '' ?>>
            <p class="hint" id="name-hint">От 2 до 100 символов, отображается в карточке профиля.</p>
            <?php if (isset($errors['name'])): ?>
                <p class="error" id="name-error"><?= e($errors['name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field<?= isset($errors['bio']) ? ' field--invalid' : '' ?>">
            <label for="bio">О себе</label>
            <textarea id="bio" name="bio" rows="6"
                      aria-describedby="bio-hint<?= isset($errors['bio']) ? ' bio-error' : '' ?>"
                      <?= isset($errors['bio']) ? 'aria-invalid="true"' : '' ?>><?= e($form['bio']) ?></textarea>
            <p class="hint" id="bio-hint">
                Не более 1000 символов &middot; введено <?= mb_strlen($form['bio']) ?>.
            </p>
            <?php if (isset($errors['bio'])): ?>
                <p class="error" id="bio-error"><?= e($errors['bio']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field<?= isset($errors['skills']) ? ' field--invalid' : '' ?>">
            <label for="skills">Навыки и предметы помощи</label>
            <input id="skills" name="skills" type="text" maxlength="255"
                   value="<?= e($form['skills']) ?>" placeholder="PHP, SQL, SQLite"
                   aria-describedby="skills-hint<?= isset($errors['skills']) ? ' skills-error' : '' ?>"
                   <?= isset($errors['skills']) ? 'aria-invalid="true"' : '' ?>>
            <p class="hint" id="skills-hint">
                Через запятую. Не более 255 символов &middot; введено <?= mb_strlen($form['skills']) ?>.
            </p>
            <?php if (isset($errors['skills'])): ?>
                <p class="error" id="skills-error"><?= e($errors['skills']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button class="btn btn--primary" type="submit">Сохранить изменения</button>
            <a class="btn btn--ghost" href="profile.php">Отмена</a>
        </div>
    </form>

    <aside class="panel panel--aside">
        <span class="eyebrow">Правила</span>
        <ul class="rules">
            <li><strong>Имя</strong><span>2–100 символов</span></li>
            <li><strong>О себе</strong><span>до 1000 символов</span></li>
            <li><strong>Навыки</strong><span>через запятую, до 255</span></li>
            <li><strong>ID и логин</strong><span>только чтение</span></li>
        </ul>
        <p class="aside-note">
            ID пользователя берётся из сессии, поэтому изменить чужой профиль через форму нельзя.
        </p>
    </aside>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
