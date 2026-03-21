<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$next_game = $db->query("
    SELECT ng.team, p.name
    FROM next_game ng
    JOIN players p ON p.id = ng.player_id
    ORDER BY ng.team, p.name
")->fetchAll();

$bibs    = array_values(array_filter($next_game, fn($r) => $r['team'] === 'bibs'));
$colours = array_values(array_filter($next_game, fn($r) => $r['team'] === 'colours'));
$railway = $db->query("SELECT railway FROM next_game_meta WHERE id = 1")->fetchColumn() ?: null;

render_header('Team Sheet', 'Team Sheet');
?>
<div class="container">
    <h1 class="page-title">Team Sheet</h1>
    <?php if (empty($next_game)): ?>
    <p class="tbc">Teams TBC — check back soon.</p>
    <?php else: ?>
    <div class="teamsheet-grid">
        <div class="team-card team-card--bibs">
            <h2>Bibs <?php if ($railway === 'bibs'): ?><span class="railway-badge">Railway end</span><?php endif; ?></h2>
            <ul class="player-list">
                <?php foreach ($bibs as $p): ?>
                <li><?= htmlspecialchars($p['name']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="team-card team-card--colours">
            <h2>Colours <?php if ($railway === 'colours'): ?><span class="railway-badge">Railway end</span><?php endif; ?></h2>
            <ul class="player-list">
                <?php foreach ($colours as $p): ?>
                <li><?= htmlspecialchars($p['name']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
