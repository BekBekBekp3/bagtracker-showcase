<?php
// Snipe list storage, shared by sniper.php and snipe_api.php.
// The file lives outside the repo; lighttpd may write it via a ReadWritePaths drop-in.
const SNIPE_FILE = '/var/lib/mpsniper/snipe_list.json';

function snipe_read(): array {
    $fp = @fopen(SNIPE_FILE, 'r');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    $list = json_decode(stream_get_contents($fp), true);
    flock($fp, LOCK_UN);
    fclose($fp);
    return is_array($list) ? $list : [];
}

// Read, change and write the list under an exclusive lock.
// $change gets the list and returns the new list. Returns the new list.
function snipe_update(callable $change): array {
    $fp = fopen(SNIPE_FILE, 'c+');
    if (!$fp) throw new RuntimeException('Cannot open ' . SNIPE_FILE);
    try {
        flock($fp, LOCK_EX);
        $list = json_decode(stream_get_contents($fp), true);
        $list = array_values($change(is_array($list) ? $list : []));
        $json = json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('Cannot encode snipe list');
        rewind($fp);
        ftruncate($fp, 0);
        if (fwrite($fp, $json) !== strlen($json)) throw new RuntimeException('Cannot write ' . SNIPE_FILE);
        fflush($fp);
        return $list;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
