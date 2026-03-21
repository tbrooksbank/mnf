<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$ng = $db->query("SELECT teams_announced, railway, expected_date FROM next_game WHERE id = 1")->fetch() ?: [];
$teams_announced = (bool)($ng['teams_announced'] ?? 0);
$railway         = $ng['railway'] ?? null;
$expected_date   = $ng['expected_date'] ?? null;
$date_display    = $expected_date ? (new DateTime($expected_date))->format('D j M') : null;

$next_game = [];
if ($teams_announced) {
    $next_game = $db->query("
        SELECT ngp.team, p.name
        FROM next_game_players ngp
        JOIN players p ON p.id = ngp.player_id
        ORDER BY ngp.team, p.name
    ")->fetchAll();
}

$bibs    = array_values(array_filter($next_game, fn($r) => $r['team'] === 'bibs'));
$colours = array_values(array_filter($next_game, fn($r) => $r['team'] === 'colours'));

render_header('Team Sheet', 'Team Sheet');
?>
<div class="container">
    <h1 class="page-title">Team Sheet</h1>
    <?php if ($date_display): ?>
    <p class="next-game-date">Next game: <?= htmlspecialchars($date_display) ?></p>
    <?php endif; ?>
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
