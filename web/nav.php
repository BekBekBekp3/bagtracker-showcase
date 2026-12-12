<?php
// Shared navbar links. Logged in: every page. Logged out: only the public ones.
// Included by the PHP pages; index.html fetches it directly (returns the <li> list).

function nav_links(string $active = ''): void {
    $logged_in = isset($_SESSION['user']);
    $links = $logged_in ? [
        'index.html' => 'Home',
        'index.php' => 'All items',
        'items.php' => 'Inventory',
        'add-items.php' => 'Add item',
        'forsendelser.php' => 'Pakker',
        'bulk.php' => 'Ret flere',
        'nye.php' => 'Nye',
        'modeller.php' => 'Modeller',
        'maaned.php' => 'Måneder',
        'udtraek.php' => 'Udtræk',
        'sniper.php' => 'Sniper',
        'profil.php' => 'Profil',
    ] : [
        'index.html' => 'Home',
        'index.php' => 'All items',
        'login.php' => 'Login',
    ];
    if ($active === '') $active = basename($_SERVER['SCRIPT_NAME'] ?? '');
    foreach ($links as $href => $label) {
        $cur = $href === $active ? ' style="text-decoration:underline" aria-current="page"' : '';
        echo '<li><a href="' . $href . '"' . $cur . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "</a></li>\n";
    }
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'nav.php') {
    session_start();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    nav_links($_GET['active'] ?? 'index.html');
}
