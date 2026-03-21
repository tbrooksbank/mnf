<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();
$matches = $db->query("SELECT * FROM matches ORDER BY date DESC")->fetchAll();

render_header('Results', 'Results');
?>
<div class="container">
    <h1 class="page-title">Results</h1>
    <?php if (empty($matches)): ?>
    <p class="empty-state">No results yet.</p>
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
        <a class="result-card result-card--<?= $result ?>" href="/match.php?id=<?= $m['id'] ?>">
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
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
