<?php
// media.php
// Serves uploaded images from the private uploads folder. Only known image
// types are sent, with a fixed Content-Type and a sandbox CSP, so an uploaded
// file can never run as code or render as HTML.

require_once __DIR__ . '/app/bootstrap.php';

if (!lp_installed()) {
    http_response_code(404);
    exit;
}

$path = upload_path(isset($_GET['f']) ? (string) $_GET['f'] : '');
if ($path === null) {
    http_response_code(404);
    exit;
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!isset(allowed_image_types()[$mime])) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
$mtime = filemtime($path);
$etag = '"' . md5(basename($path) . $size . $mtime) . '"';

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: public, max-age=2592000, immutable');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
readfile($path);
