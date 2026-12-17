<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();
logout_user();
redirect('login.php');
