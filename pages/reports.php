<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Reports';

/* ------------------------------------------------------------
 * FETCH BATCH LIST
 * ---------------------------------------------------------- */
try {
    $batchList = $pdo->query("
        SELECT b.id, b.batch_code, p.pond_name, s.common_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
        ORDER BY b.batch_code ASC
    ")->fetchAll();
} catch (PDOException $e) {
    $batchList = [];
}

$selectedId = (int)($_GET['batch_id'] ?? 0);
if ($selectedId <= 0 && !empty($batchList)) {
    $selectedId = (int)$batchList[0]['id'];
}

$batch = null; $metrics = null;
$growthLabels = []; $growthData = []; $biomassData = [];
$feedLabels = []; $cumFeedData = []; $dailyFeedData = [];

if ($selectedId > 0) {
    try {
        /* Batch details */
        $stmt = $pdo->prepare("
            SELECT b.*, p.pond_name, s.common_name, s.scientific_name
            FROM batches b
            LEFT JOIN ponds p ON b.pond_id = p.id
            LEFT JOIN species s ON b.species_id = s.id
            WHERE b.id = :id
        ");
        $stmt->execute([':id' => $selectedId]);
        $batch = $stmt->fetch();

        if ($batch) {
            /* ---------- Compute FCR metrics ---------- */
            $initialBiomass = ($batch['initial_count'] * $batch['initial_avg_weight_g']) / 1000;

            if ($batch['status'] === 'harvested' && $batch['harvest_weight_kg']) {
                $finalBiomass = (float)$batch['harvest_weight_kg'];
            } else {
                $finalBiomass = ($batch['current_count'] * $batch['current_avg_weight_g']) / 1000;
            }

            $weightGain = $finalBiomass - $initialBiomass;

            $feedStmt = $pdo->prepare("
                SELECT COALESCE(SUM(quantity_kg),0) AS total_feed,
                       COALESCE(SUM(mortality_count),0) AS total_mortality
                FROM feeding_logs WHERE batch_id = :id
            ");
            $feedStmt->execute([':id' => $selectedId]);
            $agg = $feedStmt->fetch();
            $totalFeed = (float)$agg['total_feed'];
            $totalMortality = (int)$agg['total_mortality'];

            $fcr = ($weightGain > 0) ? ($totalFeed / $weightGain) : 0;

            $endDate = ($batch['status'] === 'harvested' && $batch['harvest_date'])
                     ? new DateTime($batch['harvest_date']) : new DateTime();
            $days = (new DateTime($batch['stocking_date']))->diff($endDate)->days;

            $metrics = [
                'initial_biomass' => $initialBiomass,
                'final_biomass'   => $finalBiomass,
                'weight_gain'     => $weightGain,
                'total_feed'      => $totalFeed,
                'total_mortality' => $totalMortality,
                'fcr'             => $fcr,
                'days'            => $days
            ];

            /* ---------- Growth records for chart ---------- */
            $gStmt = $pdo->prepare("
                SELECT sample_date, avg_weight_g, estimated_biomass_kg
                FROM growth_records WHERE batch_id = :id ORDER BY sample_date ASC
            ");
            $gStmt->execute([':id' => $selectedId]);
            foreach ($gStmt->fetchAll() as $g) {
                $growthLabels[] = formatDate($g['sample_date']);
                $growthData[]   = (float)$g['avg_weight_g'];
                $biomassData[]  = (float)$g['estimated_biomass_kg'];
            }

            /* ---------- Feeding logs for cumulative chart ---------- */
            $fStmt = $pdo->prepare("
                SELECT feed_date, quantity_kg FROM feeding_logs
                WHERE batch_id = :id ORDER BY feed_date ASC
            ");
            $fStmt->execute([':id' => $selectedId]);
            $running = 0;
            foreach ($fStmt->fetchAll() as $f) {
                $running += (float)$f['quantity_kg'];
                $feedLabels[]    = formatDate($f['feed_date']);
                $dailyFeedData[] = (float)$f['quantity_kg'];
                $cumFeedData[]   = round($running, 2);
            }
        }
    } catch (PDOException $e) {
        $batch = null;
    }
}

/* FCR quality rating */
function fcrBadge($fcr) {
    if ($fcr <= 0)   return ['bg-secondary', 'No Data'];
    if ($fcr < 1.5) return ['bg-success', 'Excellent'];
    if ($fcr < 2.0) return ['bg-info text-dark', 'Good'];
    if ($fcr < 2.5) return ['bg-warning text-dark', 'Fair'];
    return ['bg-danger', 'Poor'];
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header no-print">
    <div>
        <h2>Reports and Analytics</h2>
        <p>Visualize growth trends, feed consumption and Feed Conversion Ratio per batch.</p>
    </div>
    <button type="button" class="btn btn-outline-primary" onclick="window.print()">
        <i class="fa-solid fa-print me-2"></i>Print Report
    </button>
</div>

<?php if (empty($batchList)): ?>
<div class="alert alert-warning">
    <i class="fa-solid fa-triangle-exclamation me-2"></i>
    No batches exist yet. <a href="<?= BASE_URL ?>/pages/batches.php" class="alert-link">Stock a batch</a> to generate reports.
</div>
<?php else: ?>

<!-- Batch selector -->
<div class="card mb-4 no-print">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-auto"><label class="form-label mb-0 fw-semibold">Select batch:</label></div>
            <div class="col-auto">
                <select name="batch_id" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($batchList as $b): ?>
                        <option value="<?= $b['id'] ?>" <?= $selectedId === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b['batch_code']) ?> — <?= htmlspecialchars($b['pond_name']) ?> — <?= htmlspecialchars($b['common_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?php if ($batch && $metrics): ?>
<?php $badge = fcrBadge($metrics['fcr']); ?>

<!-- Report header -->
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1 text-primary"><?= htmlspecialchars($batch['batch_code']) ?></h4>
                <div class="text-muted">
                    <?= htmlspecialchars($batch['common_name']) ?>
                    (<em><?= htmlspecialchars($batch['scientific_name']) ?></em>) &middot;
                    <?= htmlspecialchars($batch['pond_name']) ?> &middot;
                    Stocked <?= formatDate($batch['stocking_date']) ?>
                </div>
            </div>
            <span class="badge <?= $batch['status'] === 'active' ? 'bg-success' : ($batch['status'] === 'harvested' ? 'bg-info text-dark' : 'bg-danger') ?>" style="font-size:14px;padding:8px 14px;">
                <?= ucfirst($batch['status']) ?>
            </span>
        </div>
    </div>
</div>

<!-- Metric cards -->
<div class="row g-4 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= $metrics['fcr'] > 0 ? number_format($metrics['fcr'], 2) : '—' ?></div>
            <div class="stat-label">FCR</div>
            <span class="badge <?= $badge[0] ?> mt-2"><?= $badge[1] ?></span>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= number_format($metrics['total_feed'], 1) ?></div>
            <div class="stat-label">Total Feed (kg)</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= number_format($metrics['weight_gain'], 1) ?></div>
            <div class="stat-label">Weight Gain (kg)</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= number_format($metrics['final_biomass'], 1) ?></div>
            <div class="stat-label">Final Biomass (kg)</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= number_format($metrics['total_mortality']) ?></div>
            <div class="stat-label">Mortality</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card h-100"><div class="card-body text-center">
            <div class="stat-value" style="font-size:26px;"><?= $metrics['days'] ?></div>
            <div class="stat-label">Days</div>
        </div></div>
    </div>
</div>

<!-- Charts -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="fa-solid fa-chart-line me-2 text-primary"></i>Growth Trend (Avg Weight & Biomass)</div>
            <div class="card-body">
                <?php if (empty($growthLabels)): ?>
                    <p class="text-muted text-center py-4 mb-0">No growth records yet for this batch.</p>
                <?php else: ?>
                    <div style="height:300px;"><canvas id="growthChart"></canvas></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="fa-solid fa-chart-area me-2 text-primary"></i>Cumulative Feed Consumption (kg)</div>
            <div class="card-body">
                <?php if (empty($feedLabels)): ?>
                    <p class="text-muted text-center py-4 mb-0">No feeding logs yet for this batch.</p>
                <?php else: ?>
                    <div style="height:300px;"><canvas id="feedChart"></canvas></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- FCR explanation -->
<div class="alert no-print" style="background:#f0fdfa;border:1px solid #99f6e4;color:#115e59;">
    <i class="fa-solid fa-circle-info me-2"></i>
    <strong>How FCR is calculated:</strong> FCR = Total Feed (kg) ÷ Weight Gain (kg).
    An FCR of <?= $metrics['fcr'] > 0 ? number_format($metrics['fcr'], 2) : '—' ?> means
    <?= number_format($metrics['fcr'], 2) ?> kg of feed produced 1 kg of fish growth for this batch.
    Lower values indicate better feed efficiency.
</div>

<?php endif; ?>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var teal = '#0f766e';
    var blue = '#0891b2';

    var growthEl = document.getElementById('growthChart');
    if (growthEl && window.Chart) {
        new Chart(growthEl, {
            type: 'line',
            data: {
                labels: <?= json_encode($growthLabels) ?>,
                datasets: [
                    {
                        label: 'Avg Weight (g)',
                        data: <?= json_encode($growthData) ?>,
                        borderColor: teal,
                        backgroundColor: 'rgba(15,118,110,0.15)',
                        yAxisID: 'y',
                        tension: 0.35,
                        fill: true,
                        pointRadius: 4
                    },
                    {
                        label: 'Biomass (kg)',
                        data: <?= json_encode($biomassData) ?>,
                        borderColor: blue,
                        backgroundColor: 'transparent',
                        yAxisID: 'y1',
                        tension: 0.35,
                        borderDash: [6, 4],
                        pointRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    y:  { position: 'left',  title: { display: true, text: 'Avg Weight (g)' } },
                    y1: { position: 'right', title: { display: true, text: 'Biomass (kg)' }, grid: { drawOnChartArea: false } }
                }
            }
        });
    }

    var feedEl = document.getElementById('feedChart');
    if (feedEl && window.Chart) {
        new Chart(feedEl, {
            type: 'line',
            data: {
                labels: <?= json_encode($feedLabels) ?>,
                datasets: [{
                    label: 'Cumulative Feed (kg)',
                    data: <?= json_encode($cumFeedData) ?>,
                    borderColor: blue,
                    backgroundColor: 'rgba(8,145,178,0.18)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: { y: { title: { display: true, text: 'kg' } } }
            }
        });
    }
});
</script>

<style>
@media print {
    .no-print, .sidebar, .topbar { display: none !important; }
    .main-area { margin-left: 0 !important; }
    body { background: #fff; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>