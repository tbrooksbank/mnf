<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$date_from = $_GET['from'] ?? '';
$date_to   = $_GET['to']   ?? '';

$where = [];
$params = [];
if ($date_from !== '') {
    $where[] = 'm.date >= :from';
    $params[':from'] = $date_from;
}
if ($date_to !== '') {
    $where[] = 'm.date <= :to';
    $params[':to'] = $date_to;
}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
    SELECT
        p.id,
        p.name,
        mp.team,
        m.bibs_goals,
        m.colours_goals
    FROM match_players mp
    JOIN players p ON p.id = mp.player_id
    JOIN matches m ON m.id = mp.match_id
    $where_sql
    ORDER BY m.date ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stats = [];
foreach ($rows as $row) {
    $id = $row['id'];
    if (!isset($stats[$id])) {
        $stats[$id] = ['id' => $id, 'name' => $row['name'], 'P' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'GF' => 0, 'GA' => 0, 'Pts' => 0, 'form' => []];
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
    if ($gf > $ga)       { $s['W']++; $s['Pts'] += 3; $s['form'][] = 'W'; }
    elseif ($gf === $ga) { $s['D']++; $s['Pts'] += 1; $s['form'][] = 'D'; }
    else                 { $s['L']++;                  $s['form'][] = 'L'; }
}
unset($s);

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

    <div class="table-filter">
        <div class="table-filter__quick">
            <a href="/table.php?from=2025-01-01&to=2025-12-31"
               class="btn btn-sm <?= ($date_from === '2025-01-01' && $date_to === '2025-12-31') ? 'btn-primary' : 'btn-secondary' ?>">2025</a>
            <a href="/table.php?from=2026-01-01&to=2026-12-31"
               class="btn btn-sm <?= ($date_from === '2026-01-01' && $date_to === '2026-12-31') ? 'btn-primary' : 'btn-secondary' ?>">2026</a>
            <a href="/table.php"
               class="btn btn-sm <?= ($date_from === '' && $date_to === '') ? 'btn-primary' : 'btn-secondary' ?>">All Time</a>
        </div>
        <form method="get" action="/table.php" class="table-filter__form">
            <div class="table-filter__dates">
                <label>From <input type="date" name="from" value="<?= htmlspecialchars($date_from) ?>"></label>
                <label>To <input type="date" name="to" value="<?= htmlspecialchars($date_to) ?>"></label>
            </div>
            <button type="submit" class="btn btn-sm btn-primary">Apply</button>
            <?php if ($date_from !== '' || $date_to !== ''): ?>
            <a href="/table.php" class="btn btn-sm btn-secondary">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($stats)): ?>
    <p class="empty-state">No matches played in this period.</p>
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
                    <th class="col-form">Form</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stats as $i => $s): ?>
                <?php $gd = $s['GF'] - $s['GA']; $pos = $i + 1; ?>
                <?php $form5 = array_slice($s['form'], -5); ?>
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
                    <td class="col-form">
                        <div class="form-dots">
                        <?php foreach ($form5 as $r): ?>
                            <span class="form-dot form-dot--<?= strtolower($r) ?>" title="<?= $r === 'W' ? 'Win' : ($r === 'D' ? 'Draw' : 'Loss') ?>"><?= $r ?></span>
                        <?php endforeach; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
