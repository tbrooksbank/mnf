<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$player_count = $db->query("SELECT COUNT(*) FROM players")->fetchColumn();
$match_count  = $db->query("SELECT COUNT(*) FROM matches")->fetchColumn();
$outstanding_pence = (int)$db->query("
    SELECT
        COALESCE((
            SELECT SUM(
                (SELECT fr.amount_pence FROM fee_rates fr
                 WHERE fr.effective_from <= m.date
                 ORDER BY fr.effective_from DESC LIMIT 1)
            )
            FROM match_players mp
            JOIN matches m ON m.id = mp.match_id
            WHERE m.date >= '2026-01-01'
        ), 0)
        - COALESCE((SELECT SUM(amount_pence) FROM payments), 0)
        AS net_pence
")->fetchColumn();

render_header('Admin', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Admin Dashboard</h1>

    <div class="stat-row">
        <div class="stat-card">
            <span class="stat-number"><?= $player_count ?></span>
            <span class="stat-label">Players</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?= $match_count ?></span>
            <span class="stat-label">Matches logged</span>
        </div>
        <div class="stat-card">
            <span class="stat-number stat-number--outstanding">&pound;<?= number_format($outstanding_pence / 100, 2) ?></span>
            <span class="stat-label">Outstanding fees</span>
        </div>
    </div>

    <nav class="admin-nav">
        <a href="/admin/add_match.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#9917;</span>
            <span>Add Match Result</span>
        </a>
        <a href="/admin/edit_matches.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#9998;</span>
            <span>Edit Past Results</span>
        </a>
        <a href="/admin/players.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128101;</span>
            <span>Manage Players</span>
        </a>
        <a href="/admin/teamsheet.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128203;</span>
            <span>Set Next Game Teams</span>
        </a>
        <a href="/admin/payments.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128178;</span>
            <span>Payments</span>
        </a>
        <a href="/admin/fee_rates.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128200;</span>
            <span>Fee Rates</span>
        </a>
        <a href="/admin/import_edn.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128229;</span>
            <span>Import EDN Data</span>
        </a>
    </nav>
</div>
<?php render_footer(); ?>
