<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$recent_match = $db->query("SELECT * FROM matches ORDER BY date DESC LIMIT 1")->fetch();

$ng = $db->query("SELECT teams_announced, railway FROM next_game WHERE id = 1")->fetch() ?: [];
$teams_announced = (bool)($ng['teams_announced'] ?? 0);
$railway = $ng['railway'] ?? null;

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

render_header('Home', 'Home');
?>
<div class="container">
    <h1 class="page-title">Monday Night Football</h1>

    <section class="home-section">
        <h2>Next Game</h2>
        <?php if (empty($next_game)): ?>
        <p class="tbc">Teams TBC — check back soon.</p>
        <?php else: ?>
        <div class="teamsheet-grid">
            <div class="team-card team-card--bibs<?= $railway === 'bibs' ? ' team-card--railway' : '' ?>">
                <h3>Bibs<?php if ($railway === 'bibs'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h3>
                <ul class="player-list">
                    <?php foreach ($bibs as $p): ?>
                    <li><?= htmlspecialchars($p['name']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="team-card team-card--colours<?= $railway === 'colours' ? ' team-card--railway' : '' ?>">
                <h3>Colours<?php if ($railway === 'colours'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h3>
                <ul class="player-list">
                    <?php foreach ($colours as $p): ?>
                    <li><?= htmlspecialchars($p['name']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($recent_match): ?>
    <?php
        $bg = $recent_match['bibs_goals'];
        $cg = $recent_match['colours_goals'];
        if ($bg > $cg) $result = 'bibs';
        elseif ($cg > $bg) $result = 'colours';
        else $result = 'draw';
    ?>
    <section class="home-section">
        <h2>Last Result</h2>
        <div class="result-card result-card--<?= $result ?>">
            <span class="result-date"><?= htmlspecialchars($recent_match['date']) ?></span>
            <div class="result-score">
                <span class="team-name">Bibs</span>
                <span class="score"><?= $bg ?> &mdash; <?= $cg ?></span>
                <span class="team-name">Colours</span>
            </div>
            <div class="result-meta">
                <?php if ($result !== 'draw'): ?>
                <span class="result-badge result-badge--win"><?= ucfirst($result) ?> win</span>
                <?php else: ?>
                <span class="result-badge result-badge--draw">Draw</span>
                <?php endif; ?>
                <span class="railway-badge">Railway: <?= $recent_match['bibs_railway'] ? 'Bibs' : 'Colours' ?></span>
            </div>
        </div>
    </section>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
