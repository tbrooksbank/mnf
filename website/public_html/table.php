<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$rows = $db->query("
    SELECT
        p.id,
        p.name,
        mp.team,
        m.bibs_goals,
        m.colours_goals
    FROM match_players mp
    JOIN players p ON p.id = mp.player_id
    JOIN matches m ON m.id = mp.match_id
")->fetchAll();

$stats = [];
foreach ($rows as $row) {
    $id = $row['id'];
    if (!isset($stats[$id])) {
        $stats[$id] = ['id' => $id, 'name' => $row['name'], 'P' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'GF' => 0, 'GA' => 0, 'Pts' => 0];
    }
    $s = &$stats[$id];
    $s['P']++;
    if ($row['team'] === 'bibs') {
        $gf = $row['bibs_goals'];
        $ga = $row['colours_goals'];
    } else {
        $gf = $row['colours_goals'];
        $ga = $row['bibs_goals'];
    }
    $s['GF'] += $gf;
    $s['GA'] += $ga;
    if ($gf > $ga)      { $s['W']++; $s['Pts'] += 3; }
    elseif ($gf === $ga) { $s['D']++; $s['Pts'] += 1; }
    else                 { $s['L']++; }
}

usort($stats, function ($a, $b) {
    $gd_a = $a['GF'] - $a['GA'];
    $gd_b = $b['GF'] - $b['GA'];
    if ($b['Pts'] !== $a['Pts']) return $b['Pts'] - $a['Pts'];
    if ($gd_b !== $gd_a) return $gd_b - $gd_a;
    return strcmp($a['name'], $b['name']);
});

render_header('Table', 'Table');
?>
<div class="container">
    <h1 class="page-title">League Table</h1>
    <?php if (empty($stats)): ?>
    <p class="empty-state">No matches played yet.</p>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="league-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th class="col-name">Player</th>
                    <th>P</th>
                    <th>W</th>
                    <th>D</th>
                    <th>L</th>
                    <th>GF</th>
                    <th>GA</th>
                    <th>GD</th>
                    <th>Pts</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stats as $i => $s): ?>
                <?php $gd = $s['GF'] - $s['GA']; $pos = $i + 1; ?>
                <tr class="<?= $pos === 1 ? 'rank-1' : ($pos <= 3 ? 'rank-top' : '') ?>">
                    <td><?= $pos ?></td>
                    <td class="col-name"><a href="/player.php?id=<?= $s['id'] ?>" class="player-link"><?= htmlspecialchars($s['name']) ?></a></td>
                    <td><?= $s['P'] ?></td>
                    <td><?= $s['W'] ?></td>
                    <td><?= $s['D'] ?></td>
                    <td><?= $s['L'] ?></td>
                    <td><?= $s['GF'] ?></td>
                    <td><?= $s['GA'] ?></td>
                    <td><?= $gd > 0 ? '+' . $gd : $gd ?></td>
                    <td><strong><?= $s['Pts'] ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
