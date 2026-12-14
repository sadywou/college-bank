<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$userId = require_login();
$user   = find_user($userId);

if ($user === null) {
    // Сессия ссылается на удалённого пользователя — сбрасываем её.
    unset($_SESSION['user_id']);
    flash('error', 'Профиль не найден. Войдите заново.');
    redirect('login.php');
}

$skills = split_skills($user['skills']);

$pageTitle = 'Личный кабинет';
$activeNav = 'profile';

require __DIR__ . '/partials/header.php';
?>
<header class="page-head">
    <span class="eyebrow">Личный кабинет</span>
    <h1>Профиль</h1>
    <p>Данные текущей сессии. Изменения применяются только к вашему профилю.</p>
</header>

<div class="tiles">
    <div class="tile">
        <span class="tile__label">ID в системе</span>
        <span class="tile__value">#<?= (int) $user['id'] ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Дата регистрации</span>
        <span class="tile__value"><?= e(format_date($user['created_at'])) ?></span>
    </div>
    <div class="tile">
        <span class="tile__label">Навыков в профиле</span>
        <span class="tile__value"><?= count($skills) ?></span>
    </div>
</div>

<div class="grid">
    <section class="panel">
        <div class="identity">
            <span class="avatar avatar--lg" aria-hidden="true"><?= e(mb_substr($user['name'], 0, 1)) ?></span>
            <div>
                <h2 class="identity__name"><?= e($user['name']) ?></h2>
                <span class="identity__email"><?= e($user['email']) ?></span>
            </div>
        </div>

        <p class="identity__note">Логин и дата регистрации доступны только для чтения.</p>

        <a class="btn btn--primary btn--block" href="profile_edit.php">Редактировать профиль</a>
    </section>

    <section class="panel">
        <h2 class="panel__title">О себе</h2>
        <?php if (trim($user['bio']) !== ''): ?>
            <p class="bio"><?= nl2br(e($user['bio'])) ?></p>
        <?php else: ?>
            <p class="muted">Раздел пока не заполнен.</p>
        <?php endif; ?>

        <h2 class="panel__title">Навыки и предметы помощи</h2>
        <?php if ($skills): ?>
            <ul class="tags">
                <?php foreach ($skills as $skill): ?>
                    <li class="tag"><?= e($skill) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">Навыки не указаны.</p>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
