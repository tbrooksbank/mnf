<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();

$matches = $db->query("
    SELECT m.id, m.date, m.bibs_goals, m.colours_goals, m.bibs_railway,
           (SELECT COUNT(*) FROM match_players mp WHERE mp.match_id = m.id) AS player_count
    FROM matches m
    ORDER BY m.date DESC, m.id DESC
    LIMIT 100
")->fetchAll();

render_header('Edit Past Results', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Edit Past Results</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if (isset($_GET['deleted'])): ?>
    <div class="alert alert-success">Match deleted.</div>
    <?php endif; ?>

    <?php if (empty($matches)): ?>
    <p class="empty-state">No matches yet.</p>
    <?php else: ?>
    <div class="results-list">
        <?php foreach ($matches as $m): ?>
        <?php
            $bg = $m['bibs_goals'];
            $cg = $m['colours_goals'];
            if ($bg > $cg) $result = 'bibs';
            elseif ($cg > $bg) $result = 'colours';
            else $result = 'draw';
        ?>
        <div class="result-card result-card--<?= $result ?>">
            <span class="result-date"><?= htmlspecialchars($m['date']) ?></span>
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
                <span class="railway-badge">Railway: <?= $m['bibs_railway'] ? 'Bibs' : 'Colours' ?></span>
                <span class="railway-badge"><?= (int)$m['player_count'] ?> players</span>
            </div>
            <a class="btn btn-sm btn-primary" href="/admin/edit_match.php?id=<?= (int)$m['id'] ?>">Edit</a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
