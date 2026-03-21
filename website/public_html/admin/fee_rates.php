<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_rate') {
        $effective_from = trim($_POST['effective_from'] ?? '');
        $amount_pounds  = trim($_POST['amount_pounds'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective_from)) {
            $errors[] = 'Invalid date.';
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount_pounds) || (float)$amount_pounds <= 0) {
            $errors[] = 'Amount must be a positive number (e.g. 7.00).';
        }

        if (empty($errors)) {
            $amount_pence = (int) round((float)$amount_pounds * 100);
            try {
                $db->prepare("INSERT INTO fee_rates (effective_from, amount_pence) VALUES (?, ?)")
                   ->execute([$effective_from, $amount_pence]);
                $success = 'Fee rate added.';
            } catch (PDOException $e) {
                if (str_contains($e->getMessage(), 'UNIQUE')) {
                    $errors[] = 'A rate already exists for that date.';
                } else {
                    $errors[] = 'Database error: ' . $e->getMessage();
                }
            }
        }

    } elseif ($action === 'delete_rate') {
        $id = (int)($_POST['rate_id'] ?? 0);
        $count = (int)$db->query("SELECT COUNT(*) FROM fee_rates")->fetchColumn();
        if ($count <= 1) {
            $errors[] = 'Cannot delete the only fee rate.';
        } else {
            $db->prepare("DELETE FROM fee_rates WHERE id = ?")->execute([$id]);
            $success = 'Fee rate deleted.';
        }
    }
}

$rates = $db->query("SELECT id, effective_from, amount_pence FROM fee_rates ORDER BY effective_from DESC")->fetchAll();

render_header('Fee Rates', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Fee Rates</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="admin-section">
        <h2>Add New Rate</h2>
        <form method="post" class="admin-form admin-form--inline">
            <input type="hidden" name="action" value="add_rate">
            <div class="form-group">
                <label for="effective_from">Effective From</label>
                <input type="date" id="effective_from" name="effective_from"
                       value="<?= htmlspecialchars($_POST['effective_from'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="amount_pounds">Amount (£)</label>
                <input type="number" id="amount_pounds" name="amount_pounds"
                       min="0.01" step="0.01" placeholder="7.00"
                       value="<?= htmlspecialchars($_POST['amount_pounds'] ?? '') ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Add Rate</button>
        </form>
    </div>

    <div class="admin-section">
        <h2>Existing Rates</h2>
        <?php if (empty($rates)): ?>
        <p class="empty-state">No rates defined yet.</p>
        <?php else: ?>
        <ul class="player-admin-list">
            <?php foreach ($rates as $r): ?>
            <li class="player-admin-item">
                <span>
                    <strong>&pound;<?= number_format($r['amount_pence'] / 100, 2) ?></strong> per game
                    <span class="rate-date">from <?= date('d/m/Y', strtotime($r['effective_from'])) ?></span>
                </span>
                <form method="post" style="display:inline"
                      onsubmit="return confirm('Delete this rate?')">
                    <input type="hidden" name="action" value="delete_rate">
                    <input type="hidden" name="rate_id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php render_footer(); ?>
