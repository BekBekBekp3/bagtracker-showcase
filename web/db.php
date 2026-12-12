<?php
$env = parse_ini_file('/home/bagtracker/bagtracker/.env');
$db = new mysqli('localhost', $env['DB_USER'], $env['DB_PASS'], 'mp_dashboard');
if ($db->connect_error){
    die('Db fejl: ' . $db->connect_error);
}
$db->set_charset('utf8mb4');
?>