<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: /results.php'); exit; }

$stmt = $db->prepare("SELECT * FROM matches WHERE id = ?");
$stmt->execute([$id]);
$match = $stmt->fetch();
if (!$match) { header('Location: /results.php'); exit; }

$player_rows = $db->prepare("
    SELECT mp.player_id, mp.team, p.name
    FROM match_players mp
    JOIN players p ON p.id = mp.player_id
    WHERE mp.match_id = ?
    ORDER BY mp.team, p.name
");
$player_rows->execute([$id]);
$all_players = $player_rows->fetchAll();

$bibs    = array_values(array_filter($all_players, fn($r) => $r['team'] === 'bibs'));
$colours = array_values(array_filter($all_players, fn($r) => $r['team'] === 'colours'));

$bg      = (int)$match['bibs_goals'];
$cg      = (int)$match['colours_goals'];
$result  = $bg > $cg ? 'bibs' : ($cg > $bg ? 'colours' : 'draw');
$railway = $match['bibs_railway'] ? 'bibs' : 'colours';

$date_display = (new DateTime($match['date']))->format('l, j F Y');
$page_title   = 'Match — ' . $date_display;

render_header($page_title, 'Results');
?>
<div class="container">
    <h1 class="page-title"><?= htmlspecialchars($page_title) ?></h1>
    <a href="/results.php" class="back-link">&larr; All results</a>

    <div class="result-card result-card--<?= $result ?> match-score-card">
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
            <span class="railway-badge">Railway: <?= $match['bibs_railway'] ? 'Bibs' : 'Colours' ?></span>
        </div>
    </div>

    <div class="teamsheet-grid">
        <div class="team-card team-card--bibs">
            <h2>Bibs<?php if ($railway === 'bibs'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h2>
            <div class="player-cards">
                <?php foreach ($bibs as $p): ?>
                <a class="player-card player-card--bibs" href="/player.php?id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="team-card team-card--colours">
            <h2>Colours<?php if ($railway === 'colours'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h2>
            <div class="player-cards">
                <?php foreach ($colours as $p): ?>
                <a class="player-card player-card--colours" href="/player.php?id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php render_footer(); ?>
