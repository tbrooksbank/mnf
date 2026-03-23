<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$ng = $db->query("SELECT teams_announced, railway, expected_date FROM next_game WHERE id = 1")->fetch() ?: [];
$teams_announced = (bool)($ng['teams_announced'] ?? 0);
$railway         = $ng['railway'] ?? null;
$expected_date   = $ng['expected_date'] ?? null;
$date_display    = $expected_date ? (new DateTime($expected_date))->format('l, j F Y') : null;
$page_title      = $date_display ? 'Team Sheet — ' . $date_display : 'Team Sheet';

$next_game = [];
$player_stats_map = [];
$team_stats = ['bibs' => ['played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0],
               'colours' => ['played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0]];
$h2h_matches = [];
$set_a = '';
$set_b = '';

if ($teams_announced) {
    $next_game = $db->query("
        SELECT ngp.player_id, ngp.team, p.name
        FROM next_game_players ngp
        JOIN players p ON p.id = ngp.player_id
        ORDER BY ngp.team, p.name
    ")->fetchAll();
}

$bibs    = array_values(array_filter($next_game, fn($r) => $r['team'] === 'bibs'));
$colours = array_values(array_filter($next_game, fn($r) => $r['team'] === 'colours'));

$bibs_ids    = array_map(fn($r) => (int)$r['player_id'], $bibs);
$colours_ids = array_map(fn($r) => (int)$r['player_id'], $colours);

if (!empty($bibs_ids) || !empty($colours_ids)) {
    $all_ids = array_merge($bibs_ids, $colours_ids);
    $placeholders = str_repeat('?,', count($all_ids) - 1) . '?';
    $rows = $db->prepare("
        SELECT
            mp.player_id,
            COUNT(*) AS played,
            SUM(CASE WHEN (mp.team='bibs' AND m.bibs_goals>m.colours_goals)
                      OR  (mp.team='colours' AND m.colours_goals>m.bibs_goals) THEN 1 ELSE 0 END) AS wins,
            SUM(CASE WHEN m.bibs_goals=m.colours_goals THEN 1 ELSE 0 END) AS draws,
            SUM(CASE WHEN (mp.team='bibs' AND m.bibs_goals<m.colours_goals)
                      OR  (mp.team='colours' AND m.colours_goals<m.bibs_goals) THEN 1 ELSE 0 END) AS losses
        FROM match_players mp
        JOIN matches m ON m.id = mp.match_id
        WHERE mp.player_id IN ($placeholders)
        GROUP BY mp.player_id
    ");
    $rows->execute($all_ids);
    foreach ($rows->fetchAll() as $r) {
        $player_stats_map[(int)$r['player_id']] = $r;
    }

    // Aggregate per-team totals
    foreach (['bibs' => $bibs_ids, 'colours' => $colours_ids] as $team => $ids) {
        foreach ($ids as $id) {
            if (isset($player_stats_map[$id])) {
                $s = $player_stats_map[$id];
                $team_stats[$team]['played']  += $s['played'];
                $team_stats[$team]['wins']    += $s['wins'];
                $team_stats[$team]['draws']   += $s['draws'];
                $team_stats[$team]['losses']  += $s['losses'];
            }
        }
    }
}

if (!empty($bibs_ids) && !empty($colours_ids)) {
    $bibs_ids_sorted    = $bibs_ids;    sort($bibs_ids_sorted);
    $colours_ids_sorted = $colours_ids; sort($colours_ids_sorted);
    $set_a = implode(',', $bibs_ids_sorted);
    $set_b = implode(',', $colours_ids_sorted);

    $stmt = $db->prepare("
        WITH sorted_mp AS (
            SELECT match_id, team, player_id
            FROM match_players
            ORDER BY match_id, team, player_id
        ),
        team_sets AS (
            SELECT match_id, team,
                   GROUP_CONCAT(player_id) AS player_set
            FROM sorted_mp GROUP BY match_id, team
        ),
        sides AS (
            SELECT b.match_id, b.player_set AS bibs_set, c.player_set AS colours_set
            FROM team_sets b
            JOIN team_sets c ON c.match_id = b.match_id AND c.team = 'colours'
            WHERE b.team = 'bibs'
        )
        SELECT s.match_id, m.date, m.bibs_goals, m.colours_goals, s.bibs_set
        FROM sides s
        JOIN matches m ON m.id = s.match_id
        WHERE (s.bibs_set = :a AND s.colours_set = :b)
           OR (s.bibs_set = :b2 AND s.colours_set = :a2)
        ORDER BY m.date DESC
    ");
    $stmt->execute([':a' => $set_a, ':b' => $set_b, ':b2' => $set_b, ':a2' => $set_a]);
    $h2h_matches = $stmt->fetchAll();
}

render_header($page_title, 'Team Sheet');
?>
<div class="container">
    <h1 class="page-title"><?= htmlspecialchars($page_title) ?></h1>
    <?php if (empty($next_game)): ?>
    <p class="tbc">Teams TBC — check back soon.</p>
    <?php else: ?>
    <div class="teamsheet-grid">
        <div class="team-card team-card--bibs<?= $railway === 'bibs' ? ' team-card--railway' : '' ?>">
            <h2>Bibs<?php if ($railway === 'bibs'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h2>
            <div class="player-cards">
                <?php foreach ($bibs as $p): ?>
                <a class="player-card player-card--bibs" href="/player.php?id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="team-card team-card--colours<?= $railway === 'colours' ? ' team-card--railway' : '' ?>">
            <h2>Colours<?php if ($railway === 'colours'): ?><span class="railway-badge-new">Railway</span><?php endif; ?></h2>
            <div class="player-cards">
                <?php foreach ($colours as $p): ?>
                <a class="player-card player-card--colours" href="/player.php?id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($bibs_ids) && !empty($colours_ids)): ?>
    <div class="ts-h2h">
        <button class="ts-toggle" aria-expanded="false" data-target="team-stats-body">
            <span class="ts-arrow">&#9654;</span> Team stats
        </button>
        <div id="team-stats-body" class="ts-body is-collapsed">
            <div class="ts-team-stats-grid">
                <?php foreach (['bibs' => 'Bibs', 'colours' => 'Colours'] as $team => $label):
                    $s = $team_stats[$team];
                    $win_pct = $s['played'] > 0 ? round($s['wins'] / $s['played'] * 100) : 0;
                ?>
                <div class="ts-team-stat-col ts-team-stat-col--<?= $team ?>">
                    <div class="ts-team-stat-name"><?= $label ?></div>
                    <div class="ts-team-stat-row">
                        <span class="ts-stat-item"><span class="ts-stat-val"><?= $s['played'] ?></span><span class="ts-stat-lbl">P</span></span>
                        <span class="ts-stat-item"><span class="ts-stat-val"><?= $s['wins'] ?></span><span class="ts-stat-lbl">W</span></span>
                        <span class="ts-stat-item"><span class="ts-stat-val"><?= $s['draws'] ?></span><span class="ts-stat-lbl">D</span></span>
                        <span class="ts-stat-item"><span class="ts-stat-val"><?= $s['losses'] ?></span><span class="ts-stat-lbl">L</span></span>
                        <span class="ts-stat-item"><span class="ts-stat-val"><?= $win_pct ?>%</span><span class="ts-stat-lbl">Win</span></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="ts-h2h">
        <button class="ts-toggle" aria-expanded="false" data-target="h2h-body">
            <span class="ts-arrow">&#9654;</span> Head-to-head history
        </button>
        <div id="h2h-body" class="ts-body is-collapsed">
            <?php if (empty($h2h_matches)): ?>
            <p class="ts-h2h-empty">No previous meetings with this exact line-up.</p>
            <?php else: ?>
            <table class="ts-h2h-table">
                <thead><tr><th>Date</th><th>Score</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($h2h_matches as $r):
                    $same          = ($r['bibs_set'] === $set_a);
                    $bibs_goals    = (int)$r['bibs_goals'];
                    $colours_goals = (int)$r['colours_goals'];
                    if ($bibs_goals === $colours_goals) {
                        $result       = 'Draw';
                        $result_class = 'ts-result--draw';
                    } elseif ($bibs_goals > $colours_goals) {
                        $result       = $same ? 'Bibs won'   : 'Colours won';
                        $result_class = $same ? 'ts-result--bibs' : 'ts-result--colours';
                    } else {
                        $result       = $same ? 'Colours won' : 'Bibs won';
                        $result_class = $same ? 'ts-result--colours' : 'ts-result--bibs';
                    }
                    $score    = $bibs_goals . ' &ndash; ' . $colours_goals;
                    $date_fmt = (new DateTime($r['date']))->format('j M Y');
                ?>
                <tr class="ts-h2h-row" data-href="/match.php?id=<?= (int)$r['match_id'] ?>">
                    <td><?= htmlspecialchars($date_fmt) ?></td>
                    <td class="ts-h2h-score"><?= $score ?></td>
                    <td class="<?= $result_class ?>"><?= htmlspecialchars($result) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.ts-toggle').forEach(btn => {
    btn.addEventListener('click', () => {
        const target   = document.getElementById(btn.dataset.target);
        const expanded = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', String(!expanded));
        target.classList.toggle('is-collapsed', expanded);
        btn.querySelector('.ts-arrow').textContent = expanded ? '\u25B6' : '\u25BC';
    });
});

document.querySelectorAll('.ts-h2h-row[data-href]').forEach(row => {
    row.addEventListener('click', () => { window.location.href = row.dataset.href; });
});
</script>
<?php render_footer(); ?>
