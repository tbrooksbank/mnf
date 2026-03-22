<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$db = get_db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: /table.php'); exit; }

$stmt = $db->prepare("SELECT id, name FROM players WHERE id = ?");
$stmt->execute([$id]);
$player = $stmt->fetch();
if (!$player) { header('Location: /table.php'); exit; }

// --- All matches (most recent first) ---
$match_stmt = $db->prepare("
    SELECT m.id, m.date, mp.team, m.bibs_goals, m.colours_goals
    FROM match_players mp
    JOIN matches m ON m.id = mp.match_id
    WHERE mp.player_id = ?
    ORDER BY m.date DESC
");
$match_stmt->execute([$id]);
$match_rows = $match_stmt->fetchAll();

$stats = ['P' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'GF' => 0, 'GA' => 0, 'Pts' => 0];
foreach ($match_rows as $r) {
    $stats['P']++;
    if ($r['team'] === 'bibs') { $gf = $r['bibs_goals'];   $ga = $r['colours_goals']; }
    else                       { $gf = $r['colours_goals']; $ga = $r['bibs_goals']; }
    $stats['GF'] += $gf;
    $stats['GA'] += $ga;
    if ($gf > $ga)       { $stats['W']++; $stats['Pts'] += 3; }
    elseif ($gf === $ga) { $stats['D']++; $stats['Pts'] += 1; }
    else                 { $stats['L']++; }
}

$recent_matches = array_slice($match_rows, 0, 3);
$win_pct = $stats['P'] > 0 ? round($stats['W'] / $stats['P'] * 100) : 0;
$gd      = $stats['GF'] - $stats['GA'];

// --- Matches with applicable fee (from 2026-01-01) ---
$fee_stmt = $db->prepare("
    SELECT m.id, m.date, m.bibs_goals, m.colours_goals, mp.team,
        (SELECT fr.amount_pence FROM fee_rates fr
         WHERE fr.effective_from <= m.date
         ORDER BY fr.effective_from DESC LIMIT 1) AS fee_pence
    FROM match_players mp
    JOIN matches m ON m.id = mp.match_id
    WHERE mp.player_id = ? AND m.date >= '2026-01-01'
    ORDER BY m.date ASC
");
$fee_stmt->execute([$id]);
$fee_matches = $fee_stmt->fetchAll();

// --- Total paid ---
$paid_stmt = $db->prepare("SELECT COALESCE(SUM(amount_pence), 0) FROM payments WHERE player_id = ?");
$paid_stmt->execute([$id]);
$total_paid_pence = (int)$paid_stmt->fetchColumn();

// --- Recent payments (last 3) ---
$recent_pay_stmt = $db->prepare("
    SELECT amount_pence, paid_date, note
    FROM payments
    WHERE player_id = ?
    ORDER BY paid_date DESC, id DESC
    LIMIT 3
");
$recent_pay_stmt->execute([$id]);
$recent_payments = $recent_pay_stmt->fetchAll();

$total_owed_pence = array_sum(array_column($fee_matches, 'fee_pence'));
$balance_pence    = $total_owed_pence - $total_paid_pence;

// --- Unpaid games (FIFO: oldest covered first) ---
$remaining = $total_paid_pence;
$unfunded  = [];
foreach ($fee_matches as $m) {
    if ($remaining >= (int)$m['fee_pence']) {
        $remaining -= (int)$m['fee_pence'];
    } else {
        $unfunded[] = $m;
    }
}
$unfunded = array_reverse($unfunded); // most recent first

render_header(htmlspecialchars($player['name']), 'Table');
?>
<div class="container">
    <h1 class="page-title"><?= htmlspecialchars($player['name']) ?></h1>
    <a href="/table.php" class="back-link">&larr; League Table</a>

    <div class="player-stat-grid">
        <div class="player-stat-item"><span class="ps-val"><?= $stats['P'] ?></span><span class="ps-lbl">P</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['W'] ?></span><span class="ps-lbl">W</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['D'] ?></span><span class="ps-lbl">D</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['L'] ?></span><span class="ps-lbl">L</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $win_pct ?>%</span><span class="ps-lbl">Win</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['GF'] ?></span><span class="ps-lbl">GF</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['GA'] ?></span><span class="ps-lbl">GA</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $gd > 0 ? '+' . $gd : $gd ?></span><span class="ps-lbl">GD</span></div>
        <div class="player-stat-item"><span class="ps-val"><?= $stats['Pts'] ?></span><span class="ps-lbl">Pts</span></div>
    </div>

    <?php if (!empty($recent_matches)): ?>
    <?php
    function player_match_result($r) {
        $gf = $r['team'] === 'bibs' ? (int)$r['bibs_goals'] : (int)$r['colours_goals'];
        $ga = $r['team'] === 'bibs' ? (int)$r['colours_goals'] : (int)$r['bibs_goals'];
        if ($gf > $ga) return ['W', 'win'];
        if ($gf === $ga) return ['D', 'draw'];
        return ['L', 'loss'];
    }
    ?>
    <h2 class="section-title">Recent Games</h2>
    <table class="ts-h2h-table">
        <thead><tr><th>Date</th><th>Team</th><th>Score</th><th>Result</th></tr></thead>
        <tbody>
        <?php foreach ($recent_matches as $r): ?>
        <?php [$label, $cls] = player_match_result($r); ?>
        <tr class="ts-h2h-row" data-href="/match.php?id=<?= (int)$r['id'] ?>">
            <td><?= htmlspecialchars(date('j M Y', strtotime($r['date']))) ?></td>
            <td><?= $r['team'] === 'bibs' ? 'Bibs' : 'Colours' ?></td>
            <td class="ts-h2h-score"><?= (int)$r['bibs_goals'] ?> &ndash; <?= (int)$r['colours_goals'] ?></td>
            <td><span class="result-badge result-badge--<?= $cls ?>"><?= $label ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="ts-h2h">
        <button class="ts-toggle" aria-expanded="false" data-target="payments-body">
            <span class="ts-arrow">&#9654;</span> Payments
        </button>
        <div id="payments-body" class="ts-body is-collapsed">
            <div class="pay-summary">
                <span>Due: &pound;<?= number_format($total_owed_pence / 100, 2) ?></span>
                <span>Paid: &pound;<?= number_format($total_paid_pence / 100, 2) ?></span>
                <?php if ($balance_pence === 0): ?>
                <span class="balance-settled">Settled</span>
                <?php elseif ($balance_pence > 0): ?>
                <span class="balance-owed-text">&pound;<?= number_format($balance_pence / 100, 2) ?> outstanding</span>
                <?php else: ?>
                <span class="balance-credit-text">&pound;<?= number_format(abs($balance_pence) / 100, 2) ?> credit</span>
                <?php endif; ?>
                <?php if (!empty($fee_matches)): ?>
                <a href="/player_statement.php?id=<?= $id ?>" class="statement-link">View full statement &rarr;</a>
                <?php endif; ?>
            </div>
            <?php if (!empty($unfunded)): ?>
            <p class="ts-h2h-empty"><?= count($unfunded) ?> unpaid game(s):</p>
            <table class="ts-h2h-table">
                <thead><tr><th>Date</th><th>Score</th><th>Fee</th></tr></thead>
                <tbody>
                <?php foreach ($unfunded as $r): ?>
                <tr class="ts-h2h-row" data-href="/match.php?id=<?= (int)$r['id'] ?>">
                    <td><?= htmlspecialchars(date('j M Y', strtotime($r['date']))) ?></td>
                    <td class="ts-h2h-score"><?= (int)$r['bibs_goals'] ?> &ndash; <?= (int)$r['colours_goals'] ?></td>
                    <td>&pound;<?= number_format((int)$r['fee_pence'] / 100, 2) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="ts-h2h-empty">All games paid up.</p>
            <?php endif; ?>
            <?php if (!empty($recent_payments)): ?>
            <p class="ts-h2h-empty" style="margin-top:1rem;">Recent payments:</p>
            <table class="ts-h2h-table">
                <thead><tr><th>Date</th><th>Amount</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($recent_payments as $p): ?>
                <tr>
                    <td><?= htmlspecialchars(date('j M Y', strtotime($p['paid_date']))) ?></td>
                    <td>&pound;<?= number_format((int)$p['amount_pence'] / 100, 2) ?></td>
                    <td><?= htmlspecialchars($p['note'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($match_rows)): ?>
    <div class="ts-h2h">
        <button class="ts-toggle" aria-expanded="false" data-target="all-games-body">
            <span class="ts-arrow">&#9654;</span> All Games (<?= count($match_rows) ?>)
        </button>
        <div id="all-games-body" class="ts-body is-collapsed">
            <table class="ts-h2h-table">
                <thead><tr><th>Date</th><th>Team</th><th>Score</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($match_rows as $r): ?>
                <?php [$label, $cls] = player_match_result($r); ?>
                <tr class="ts-h2h-row" data-href="/match.php?id=<?= (int)$r['id'] ?>">
                    <td><?= htmlspecialchars(date('j M Y', strtotime($r['date']))) ?></td>
                    <td><?= $r['team'] === 'bibs' ? 'Bibs' : 'Colours' ?></td>
                    <td class="ts-h2h-score"><?= (int)$r['bibs_goals'] ?> &ndash; <?= (int)$r['colours_goals'] ?></td>
                    <td><span class="result-badge result-badge--<?= $cls ?>"><?= $label ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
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
