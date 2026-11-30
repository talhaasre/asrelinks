<?php
// dev-router.php
// For local development only: makes PHP's built-in server follow the same
// rules as .htaccess.   php -S localhost:8000 dev-router.php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#^/(app|config|storage)(/|$)#', $path) || preg_match('#/\.#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
if ($path !== '/' && file_exists(__DIR__ . $path)) {
    return false;
}
if (preg_match('#^/([a-z0-9][a-z0-9-]*[a-z0-9])/?$#i', $path, $m)) {
    $_GET['s'] = $m[1];
    require __DIR__ . '/page.php';
    return true;
}
if (preg_match('#^/([a-z0-9][a-z0-9-]*[a-z0-9])/go/([0-9]+)/?$#i', $path, $m)) {
    $_GET['s'] = $m[1];
    $_GET['go'] = $m[2];
    require __DIR__ . '/page.php';
    return true;
}
return false;
