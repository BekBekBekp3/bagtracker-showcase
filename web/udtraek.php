<?php
// Money the owner takes out of the business for themself (not a business cost).
require_once __DIR__ . '/lib.php';

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $amount = in_money('amount');
        $taken_at = in_date('taken_at') ?? date('Y-m-d');
        $note = mb_substr(in_str('note'), 0, 255);
        if ($amount <= 0) $errors[] = 'Beløbet skal være over 0.';
        if (!$errors) {
            $stmt = $db->prepare('INSERT INTO withdrawals (amount, taken_at, note) VALUES (?, ?, ?)');
            $note = $note === '' ? null : $note;
            $stmt->bind_param('dss', $amount, $taken_at, $note);
            $stmt->execute();
            header('Location: udtraek.php?saved=1');
            exit();
        }
    }
    if ($action === 'delete') {
        $wid = (int)($_POST['wid'] ?? 0);
        $stmt = $db->prepare('DELETE FROM withdrawals WHERE id = ?');
        $stmt->bind_param('i', $wid);
        $stmt->execute();
        header('Location: udtraek.php');
        exit();
    }
}

$rows = $db->query('SELECT * FROM withdrawals ORDER BY taken_at DESC, id DESC')->fetch_all(MYSQLI_ASSOC);
$total = array_sum(array_map(fn($r) => (float)$r['amount'], $rows));
$result = business_result($db);

page_header('Udtræk', 'udtraek.php');
?>
        <section class="page-intro">
            <div class="section-header">
                <span>Inventory</span>
                <h1>Udtræk</h1>
                <p>Penge du tager ud af forretningen til dig selv. De er ikke en udgift og trækker ikke avancen ned, men de trækkes fra det, der er tilbage.</p>
            </div>
        </section>
        <?php if (isset($_GET['saved'])): ?><div class="notice">Udtræk gemt.</div><?php endif; ?>
        <?php if ($errors): ?><div class="error-box"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

        <div class="stats">
            <div class="stat"><span>Resultat i forretningen</span><strong class="<?= $result['business'] >= 0 ? 'pos' : 'neg' ?>"><?= signed_kr($result['business']) ?></strong></div>
            <div class="stat"><span>Udtræk i alt</span><strong><?= kr($total, 2) ?></strong><small><?= count($rows) ?> udtræk</small></div>
            <div class="stat"><span>Tilbage efter udtræk</span><strong class="<?= $result['after'] >= 0 ? 'pos' : 'neg' ?>"><?= signed_kr($result['after']) ?></strong></div>
        </div>

        <h2>Nyt udtræk</h2>
        <form method="POST" class="toolbar">
            <input type="hidden" name="action" value="add">
            <input name="amount" type="number" step="0.01" min="0.01" placeholder="Beløb (kr)" required style="width:130px;">
            <input name="taken_at" type="date" value="<?= date('Y-m-d') ?>">
            <input name="note" maxlength="255" placeholder="Note (valgfri)" style="flex:1; min-width:180px;">
            <button type="submit" class="btn btn-primary">Gem</button>
        </form>

        <h2>Alle udtræk</h2>
        <?php if (!$rows): ?>
            <p class="muted">Ingen udtræk endnu.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <tr><th>Dato</th><th class="num">Beløb</th><th>Note</th><th></th></tr>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= date_dk($r['taken_at']) ?></td>
                <td class="num"><?= kr($r['amount'], 2) ?></td>
                <td><?= h($r['note'] ?? '') ?></td>
                <td>
                    <form method="POST" onsubmit="return confirm('Slet udtrækket?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="wid" value="<?= $r['id'] ?>">
                        <button type="submit" class="btn btn-secondary btn-sm">Slet</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
        <?php endif; ?>
<?php page_footer();
