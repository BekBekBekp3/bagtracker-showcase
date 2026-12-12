<?php
// Rebuilds the model cache if it is old. Called in the background by modeller.php and model.php.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/models_lib.php';
session_write_close(); // do not block the owner's other pages meanwhile
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit(); }
set_time_limit(120); // a full scan takes about 10 s, more while the scraper is busy
model_stats($db, load_models($db), CACHE_SECONDS);
http_response_code(204);
