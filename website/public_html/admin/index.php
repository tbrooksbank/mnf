<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$player_count = $db->query("SELECT COUNT(*) FROM players")->fetchColumn();
$match_count  = $db->query("SELECT COUNT(*) FROM matches")->fetchColumn();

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
    </div>

    <nav class="admin-nav">
        <a href="/admin/add_match.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#9917;</span>
            <span>Add Match Result</span>
        </a>
        <a href="/admin/players.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128101;</span>
            <span>Manage Players</span>
        </a>
        <a href="/admin/teamsheet.php" class="admin-nav-link">
            <span class="admin-nav-icon">&#128203;</span>
            <span>Set Next Game Teams</span>
        </a>
    </nav>
</div>
<?php render_footer(); ?>
