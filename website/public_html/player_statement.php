<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: /table.php'); exit; }

$stmt = $db->prepare("SELECT id, name FROM players WHERE id = ?");
$stmt->execute([$id]);
$player = $stmt->fetch();
if (!$player) { header('Location: /table.php'); exit; }

// --- Fee-eligible games ---
$fee_stmt = $db->prepare("
    SELECT m.id, m.date,
        (SELECT fr.amount_pence FROM fee_rates fr
         WHERE fr.effective_from <= m.date
         ORDER BY fr.effective_from DESC LIMIT 1) AS fee_pence
    FROM match_players mp
    JOIN matches m ON m.id = mp.match_id
    WHERE mp.player_id = ? AND m.date >= '2026-01-01'
    ORDER BY m.date ASC
");
$fee_stmt->execute([$id]);
$fee_matches = $fee_stmt->fetchAll();

// --- All payments ---
$pay_stmt = $db->prepare("
    SELECT amount_pence, paid_date, note
    FROM payments
    WHERE player_id = ?
    ORDER BY paid_date ASC, id ASC
");
$pay_stmt->execute([$id]);
$payments = $pay_stmt->fetchAll();

// --- Build unified event list ---
// type: 'game' (debit) or 'payment' (credit)
// sort_order: payments before games on same date
$events = [];
foreach ($fee_matches as $m) {
    $events[] = ['date' => $m['date'], 'sort_order' => 1, 'type' => 'game',
                 'amount_pence' => (int)$m['fee_pence'], 'match_id' => (int)$m['id'], 'note' => null];
}
foreach ($payments as $p) {
    $events[] = ['date' => $p['paid_date'], 'sort_order' => 0, 'type' => 'payment',
                 'amount_pence' => (int)$p['amount_pence'], 'match_id' => null, 'note' => $p['note']];
}

usort($events, function ($a, $b) {
    $d = strcmp($a['date'], $b['date']);
    if ($d !== 0) return $d;
    return $a['sort_order'] - $b['sort_order'];
});

// --- Running balance (positive = owed, negative = in credit) ---
$balance = 0;
foreach ($events as &$e) {
    if ($e['type'] === 'game') {
        $balance += $e['amount_pence'];
    } else {
        $balance -= $e['amount_pence'];
    }
    $e['running_balance'] = $balance;
}
unset($e);
$final_balance = $balance;

render_header('Statement — ' . htmlspecialchars($player['name']), 'Table');
?>
<div class="container">
    <h1 class="page-title">Statement &mdash; <?= htmlspecialchars($player['name']) ?></h1>
    <a href="/player.php?id=<?= $id ?>" class="back-link">&larr; <?= htmlspecialchars($player['name']) ?></a>

    <?php if (empty($events)): ?>
    <p class="empty-state">No fee history yet.</p>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="statement-table">
            <thead>
                <tr>
                    <th class="col-date">Date</th>
                    <th class="col-desc">Description</th>
                    <th class="col-money">Debit</th>
                    <th class="col-money">Credit</th>
                    <th class="col-money">Balance</th>
                </tr>
            </thead>
            <tbody>
                <tr class="statement-opening">
                    <td></td>
                    <td>Opening balance</td>
                    <td></td>
                    <td></td>
                    <td class="col-money">&pound;0.00</td>
                </tr>
                <?php foreach ($events as $e): ?>
                <?php
                    $bal = $e['running_balance'];
                    $bal_class = $bal > 0 ? 'balance-owed-text' : ($bal < 0 ? 'balance-credit-text' : 'balance-settled');
                    $bal_display = $bal === 0
                        ? '&pound;0.00'
                        : ('&pound;' . number_format(abs($bal) / 100, 2) . ($bal > 0 ? ' owed' : ' credit'));
                ?>
                <tr class="<?= $e['type'] === 'payment' ? 'statement-row--payment' : 'statement-row--game' ?>">
                    <td class="col-date"><?= htmlspecialchars(date('j M Y', strtotime($e['date']))) ?></td>
                    <td class="col-desc">
                        <?php if ($e['type'] === 'game'): ?>
                            <a href="/match.php?id=<?= $e['match_id'] ?>" class="player-link">Match fee</a>
                        <?php else: ?>
                            Payment<?= $e['note'] ? ' &mdash; ' . htmlspecialchars($e['note']) : '' ?>
                        <?php endif; ?>
                    </td>
                    <td class="col-money statement-debit">
                        <?= $e['type'] === 'game' ? '&pound;' . number_format($e['amount_pence'] / 100, 2) : '' ?>
                    </td>
                    <td class="col-money statement-credit">
                        <?= $e['type'] === 'payment' ? '&pound;' . number_format($e['amount_pence'] / 100, 2) : '' ?>
                    </td>
                    <td class="col-money <?= $bal_class ?>"><?= $bal_display ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="statement-total">
                    <td colspan="4"><strong>Balance</strong></td>
                    <?php
                        $fc = $final_balance > 0 ? 'balance-owed-text' : ($final_balance < 0 ? 'balance-credit-text' : 'balance-settled');
                        if ($final_balance === 0)        $fd = 'Settled';
                        elseif ($final_balance > 0)      $fd = '&pound;' . number_format($final_balance / 100, 2) . ' outstanding';
                        else                             $fd = '&pound;' . number_format(abs($final_balance) / 100, 2) . ' credit';
                    ?>
                    <td class="col-money <?= $fc ?>"><strong><?= $fd ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
