<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Dashboard';

try {
    $speciesCount  = (int)$pdo->query("SELECT COUNT(*) FROM species")->fetchColumn();
    $pondCount     = (int)$pdo->query("SELECT COUNT(*) FROM ponds")->fetchColumn();
    $activePonds   = (int)$pdo->query("SELECT COUNT(*) FROM ponds WHERE status = 'active'")->fetchColumn();
    $activeBatches = (int)$pdo->query("SELECT COUNT(*) FROM batches WHERE status = 'active'")->fetchColumn();
    $totalFish     = (int)$pdo->query("SELECT COALESCE(SUM(current_count), 0) FROM batches WHERE status = 'active'")->fetchColumn();
    $feedStock     = (float)$pdo->query("SELECT COALESCE(SUM(quantity_kg), 0) FROM feed_inventory WHERE status != 'exhausted'")->fetchColumn();

    $recentBatches = $pdo->query("
        SELECT b.batch_code, b.current_count, b.current_avg_weight_g, b.status,
               p.pond_name, s.common_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
        ORDER BY b.created_at DESC
        LIMIT 5
    ")->fetchAll();

    $recentFeeds = $pdo->query("
        SELECT fl.feed_date, fl.quantity_kg, fl.feeding_session, b.batch_code
        FROM feeding_logs fl
        INNER JOIN batches b ON fl.batch_id = b.id
        ORDER BY fl.feed_date DESC, fl.id DESC
        LIMIT 6
    ")->fetchAll();

    $unfed = $pdo->query("
        SELECT b.id, b.batch_code, p.pond_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        WHERE b.status = 'active'
          AND b.id NOT IN (SELECT batch_id FROM feeding_logs WHERE feed_date = CURDATE())
    ")->fetchAll();

    $feed7 = $pdo->query("
        SELECT feed_date, SUM(quantity_kg) AS total
        FROM feeding_logs
        WHERE feed_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        GROUP BY feed_date
    ")->fetchAll();
} catch (PDOException $e) {
    $speciesCount = $pondCount = $activePonds = $activeBatches = 0;
    $totalFish = $feedStock = 0;
    $recentBatches = $recentFeeds = $unfed = $feed7 = [];
}

/* Build a continuous 7-day series for the chart */
$dayMap = [];
foreach ($feed7 as $row) {
    $dayMap[$row['feed_date']] = (float)$row['total'];
}
$chartLabels = [];
$chartData = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('d M', strtotime($d));
    $chartData[] = $dayMap[$d] ?? 0;
}

function dashBadge($status) {
    switch ($status) {
        case 'active':     return 'bg-success';
        case 'harvested':  return 'bg-info text-dark';
        case 'terminated': return 'bg-danger';
        default:           return 'bg-secondary';
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="card welcome-banner mb-4">
    <div class="card-body p-4 p-md-5">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <h2 class="fw-bold mb-2">Welcome back, <?= htmlspecialchars(getCurrentUserName()) ?> 👋</h2>
                <p class="mb-4" style="color: rgba(255,255,255,0.9);">
                    Monitor your ponds, calculate precise feed rations and track fish growth
                    from one central dashboard.
                </p>
                <a href="<?= BASE_URL ?>/pages/calculator.php" class="btn btn-light fw-bold">
                    <i class="fa-solid fa-calculator me-2"></i>Calculate Feed Ration
                </a>
            </div>
            <div class="col-lg-4 text-lg-end mt-4 mt-lg-0">
                <i class="fa-solid fa-fish-fins banner-icon"></i>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($unfed)): ?>
<div class="alert alert-warning alert-dismissible fade show">
    <i class="fa-solid fa-bell me-2"></i>
    <strong>Feeding reminder:</strong>
    <?php foreach ($unfed as $u): ?>
        <span class="badge bg-warning text-dark me-1"><?= htmlspecialchars($u['batch_code']) ?> (<?= htmlspecialchars($u['pond_name']) ?>)</span>
    <?php endforeach; ?>
    <?php echo count($unfed) === 1 ? 'has' : 'have'; ?> no feeding log today.
    <a href="<?= BASE_URL ?>/pages/feeding.php" class="alert-link ms-1">Record feeding</a>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-value"><?= htmlspecialchars($activePonds) ?></div>
                        <div class="stat-label">Active Ponds</div>
                    </div>
                    <div class="stat-icon teal"><i class="fa-solid fa-water"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-value"><?= htmlspecialchars($activeBatches) ?></div>
                        <div class="stat-label">Active Batches</div>
                    </div>
                    <div class="stat-icon blue"><i class="fa-solid fa-layer-group"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-value"><?= htmlspecialchars(number_format($totalFish)) ?></div>
                        <div class="stat-label">Total Fish Stocked</div>
                    </div>
                    <div class="stat-icon violet"><i class="fa-solid fa-fish"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-value"><?= htmlspecialchars(number_format($feedStock, 1)) ?></div>
                        <div class="stat-label">Feed Stock (kg)</div>
                    </div>
                    <div class="stat-icon amber"><i class="fa-solid fa-boxes-stacked"></i></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card table-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fa-solid fa-layer-group me-2 text-primary"></i>Recent Batches</span>
                <a href="<?= BASE_URL ?>/pages/batches.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Batch</th>
                            <th>Pond</th>
                            <th>Species</th>
                            <th>Count</th>
                            <th>Est. Biomass</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentBatches)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No batches yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentBatches as $b): ?>
                            <tr>
                                <td class="fw-semibold text-primary"><?= htmlspecialchars($b['batch_code']) ?></td>
                                <td><?= htmlspecialchars($b['pond_name'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($b['common_name'] ?? '—') ?></td>
                                <td><?= number_format($b['current_count']) ?></td>
                                <td><?= number_format(($b['current_count'] * $b['current_avg_weight_g']) / 1000, 2) ?> kg</td>
                                <td><span class="badge <?= dashBadge($b['status']) ?>"><?= ucfirst($b['status']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="fa-solid fa-chart-column me-2 text-primary"></i>Feed Used (Last 7 Days)</div>
            <div class="card-body">
                <div style="height:260px;"><canvas id="feedWeekChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card table-card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fa-solid fa-clipboard-list me-2 text-primary"></i>Recent Feeding Activity</span>
                <a href="<?= BASE_URL ?>/pages/feeding.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Batch</th>
                            <th>Session</th>
                            <th>Quantity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentFeeds)): ?>
                        <tr><td colspan="4" class="text-center py-4 text-muted">No feeding logs yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentFeeds as $f): ?>
                            <tr>
                                <td><?= formatDate($f['feed_date']) ?></td>
                                <td class="fw-semibold text-primary"><?= htmlspecialchars($f['batch_code']) ?></td>
                                <td class="text-capitalize"><?= str_replace('_', ' ', $f['feeding_session']) ?></td>
                                <td><?= number_format($f['quantity_kg'], 2) ?> kg</td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="fa-solid fa-circle-info me-2 text-primary"></i>Quick Summary</div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Fish species registered</span>
                        <strong><?= htmlspecialchars($speciesCount) ?></strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Total ponds</span>
                        <strong><?= htmlspecialchars($pondCount) ?></strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Logged in as</span>
                        <strong><?= htmlspecialchars(ucfirst($_SESSION['role'] ?? 'user')) ?></strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Today</span>
                        <strong><?= date('d M, Y') ?></strong>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('feedWeekChart');
    if (el && window.Chart) {
        new Chart(el, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [{
                    label: 'Feed (kg)',
                    data: <?= json_encode($chartData) ?>,
                    backgroundColor: 'rgba(15,118,110,0.75)',
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>