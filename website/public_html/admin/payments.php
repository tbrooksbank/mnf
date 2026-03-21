<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$errors  = [];
$success = '';

function pence_to_pounds(int $pence): string {
    return '&pound;' . number_format($pence / 100, 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_payment') {
        $player_id    = (int)($_POST['player_id'] ?? 0);
        $paid_date    = trim($_POST['paid_date'] ?? '');
        $amount_pounds = trim($_POST['amount_pounds'] ?? '');
        $note         = trim($_POST['note'] ?? '') ?: null;

        $pid_exists = $db->prepare("SELECT COUNT(*) FROM players WHERE id = ?");
        $pid_exists->execute([$player_id]);
        if ($player_id <= 0 || !$pid_exists->fetchColumn()) {
            $errors[] = 'Select a valid player.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paid_date)) {
            $errors[] = 'Invalid date.';
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount_pounds) || (float)$amount_pounds <= 0) {
            $errors[] = 'Amount must be a positive number (e.g. 7.00).';
        }

        if (empty($errors)) {
            $amount_pence = (int) round((float)$amount_pounds * 100);
            $db->prepare("INSERT INTO payments (player_id, amount_pence, paid_date, note) VALUES (?, ?, ?, ?)")
               ->execute([$player_id, $amount_pence, $paid_date, $note]);
            $success = 'Payment recorded.';
            // Clear POST state after success
            $_POST = [];
        }

    } elseif ($action === 'delete_payment') {
        $id = (int)($_POST['payment_id'] ?? 0);
        $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$id]);
        $success = 'Payment deleted.';
    }
}

// Balance summary
$balances = $db->query("
    SELECT
        p.id, p.name,
        COUNT(mp.id) AS matches_played,
        COALESCE(SUM(
            (SELECT fr.amount_pence FROM fee_rates fr
             WHERE fr.effective_from <= m.date
             ORDER BY fr.effective_from DESC LIMIT 1)
        ), 0) AS total_owed_pence,
        COALESCE(
            (SELECT SUM(py.amount_pence) FROM payments py WHERE py.player_id = p.id)
        , 0) AS total_paid_pence
    FROM players p
    LEFT JOIN match_players mp ON mp.player_id = p.id
    LEFT JOIN matches m ON m.id = mp.match_id AND m.date >= '2026-01-01'
    GROUP BY p.id, p.name
    ORDER BY p.name
")->fetchAll();

$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();

$recent_payments = $db->query("
    SELECT py.id, py.paid_date, py.amount_pence, py.note, p.name
    FROM payments py
    JOIN players p ON p.id = py.player_id
    ORDER BY py.paid_date DESC, py.id DESC
    LIMIT 20
")->fetchAll();

render_header('Payments', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Payments</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Balance Summary -->
    <div class="admin-section">
        <h2>Player Balances <span class="rate-info">(matches from 01/01/2026)</span></h2>
        <?php if (empty($balances)): ?>
        <p class="empty-state">No players yet.</p>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="league-table">
                <thead>
                    <tr>
                        <th class="col-name">Player</th>
                        <th>Matches</th>
                        <th>Owed</th>
                        <th>Paid</th>
                        <th>Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($balances as $row):
                        $balance = (int)$row['total_owed_pence'] - (int)$row['total_paid_pence'];
                        $row_class = $balance > 0 ? 'balance-owed' : ($balance < 0 ? 'balance-credit' : '');
                    ?>
                    <tr class="<?= $row_class ?>">
                        <td class="col-name"><?= htmlspecialchars($row['name']) ?></td>
                        <td><?= (int)$row['matches_played'] ?></td>
                        <td><?= pence_to_pounds((int)$row['total_owed_pence']) ?></td>
                        <td><?= pence_to_pounds((int)$row['total_paid_pence']) ?></td>
                        <td>
                            <?php if ($balance === 0): ?>
                                <span class="balance-settled">Settled</span>
                            <?php elseif ($balance > 0): ?>
                                <span class="balance-owed-text"><?= pence_to_pounds($balance) ?> owes</span>
                            <?php else: ?>
                                <span class="balance-credit-text"><?= pence_to_pounds(abs($balance)) ?> credit</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Record Payment -->
    <div class="admin-section">
        <h2>Record Payment</h2>
        <?php if (empty($players)): ?>
        <p class="empty-state">No players yet — <a href="/admin/players.php">add some first</a>.</p>
        <?php else: ?>
        <form method="post" class="admin-form">
            <input type="hidden" name="action" value="add_payment">
            <div class="form-row form-row--two-col">
                <div class="form-group">
                    <label for="player_id">Player</label>
                    <select name="player_id" id="player_id" required>
                        <option value="">— select player —</option>
                        <?php foreach ($players as $p): ?>
                        <option value="<?= $p['id'] ?>"
                            <?= ((int)($_POST['player_id'] ?? 0) === (int)$p['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="paid_date">Date</label>
                    <input type="date" id="paid_date" name="paid_date"
                           value="<?= htmlspecialchars($_POST['paid_date'] ?? date('Y-m-d')) ?>" required>
                </div>
            </div>
            <div class="form-row form-row--two-col">
                <div class="form-group">
                    <label for="amount_pounds">Amount (£)</label>
                    <input type="number" id="amount_pounds" name="amount_pounds"
                           min="0.01" step="0.01"
                           value="<?= htmlspecialchars($_POST['amount_pounds'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="note">Note (optional)</label>
                    <input type="text" id="note" name="note" maxlength="200"
                           placeholder="e.g. Cash, weeks 4–6"
                           value="<?= htmlspecialchars($_POST['note'] ?? '') ?>">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Record Payment</button>
        </form>
        <?php endif; ?>
    </div>

    <!-- Recent Payments -->
    <div class="admin-section">
        <h2>Recent Payments</h2>
        <?php if (empty($recent_payments)): ?>
        <p class="empty-state">No payments recorded yet.</p>
        <?php else: ?>
        <ul class="player-admin-list">
            <?php foreach ($recent_payments as $py): ?>
            <li class="player-admin-item">
                <span>
                    <strong><?= htmlspecialchars($py['name']) ?></strong>
                    &mdash; <?= pence_to_pounds((int)$py['amount_pence']) ?>
                    on <?= date('d/m/Y', strtotime($py['paid_date'])) ?>
                    <?php if ($py['note']): ?>
                    <span class="payment-note">(<?= htmlspecialchars($py['note']) ?>)</span>
                    <?php endif; ?>
                </span>
                <form method="post" style="display:inline"
                      onsubmit="return confirm('Delete this payment?')">
                    <input type="hidden" name="action" value="delete_payment">
                    <input type="hidden" name="payment_id" value="<?= $py['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php render_footer(); ?>
