<?php
define('ENVIRONMENT', 'production');

function cfg_env($key, $default = '') {
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

define('BASE_PATH', __DIR__);
define('BASE_URL', cfg_env('APP_BASE_URL', 'http://localhost/votacao-alianca'));

define('DB_TYPE', cfg_env('DB_TYPE', 'mysql'));
define('DB_PATH', cfg_env('DB_PATH', BASE_PATH . '/votacao.db'));
define('DB_HOST', cfg_env('DB_HOST', 'localhost'));
define('DB_USER', cfg_env('DB_USER', 'seu_usuario_mysql'));
define('DB_PASS', cfg_env('DB_PASS', 'troque-esta-senha'));
define('DB_NAME', cfg_env('DB_NAME', 'seu_banco_mysql'));
define('DB_PORT', intval(cfg_env('DB_PORT', '3306')));

define('BG_COLOR', '#000080');
define('FG_COLOR', '#FFD700');
define('LOGO_URL', BASE_URL . '/imgs/logo.png');
define('BG_IMAGE_URL', './imgs/fundo.png');

define('VOTE_HASH_SECRET', cfg_env('VOTE_HASH_SECRET', 'troque-este-segredo'));

$ADMIN_USERS = [
    cfg_env('ADMIN_USER', 'admin') => cfg_env('ADMIN_PASS', 'troque-esta-senha-admin')
];

if (ENVIRONMENT === 'production') {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 0);
    ini_set('session.use_strict_mode', 1);
}

if (ENVIRONMENT === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', BASE_PATH . '/php_errors.log');
}

date_default_timezone_set('America/Sao_Paulo');

?>
