<?php
// Serves a listing photo from PHOTO_DIR to logged-in users (also the Chrome extension).
require_once __DIR__ . '/lib.php';

$f = (string)($_GET['f'] ?? '');
if (!preg_match('/^[0-9]+_[a-f0-9]{16}\.jpg$/', $f) || !is_file(PHOTO_DIR . '/' . $f)) {
    http_response_code(404);
    exit();
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize(PHOTO_DIR . '/' . $f));
header('Cache-Control: private, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
readfile(PHOTO_DIR . '/' . $f);
