<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

redirect(current_user_id() === null ? 'login.php' : 'profile.php');
