<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    abortPage(405, 'Phương thức không được hỗ trợ.');

}

verifyCsrf();

// Xoa du lieu trong Session
$_SESSION = [];

// Xoa cookie Session
if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );

}

// Huy Session
session_destroy();

// Chuyen ve trang chu
redirect('index.php');
