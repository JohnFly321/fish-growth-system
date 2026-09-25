<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Feeding Logs';
$errors = [];
$csrf = generateCSRFToken();

$allowedTypes    = ['pellet', 'crumble', 'mash', 'granule', 'other'];
$allowedSessions = ['morning', 'evening', 'full_day'];

/* ------------------------------------------------------------
 * HANDLE FORM ACTIONS
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/feeding.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id          = (int)($_POST['id'] ?? 0);
        $batchId     = (int)($_POST['batch_id'] ?? 0);
        $feedDate    = sanitize($_POST['feed_date'] ?? '');
        $feedType    = sanitize($_POST['feed_type'] ?? 'pellet');
        $feedBrand   = sanitize($_POST['feed_brand'] ?? '');
        $quantity    = (float)($_POST['quantity_kg'] ?? 0);
        $session     = sanitize($_POST['feeding_session'] ?? 'full_day');
        $mortality   = (int)($_POST['mortality_count'] ?? 0);
        $waterTemp   = isset($_POST['water_temp']) && $_POST['water_temp'] !== '' ? (float)$_POST['water_temp'] : null;
        $phLevel     = isset($_POST['ph_level']) && $_POST['ph_level'] !== '' ? (float)$_POST['ph_level'] : null;
        $dissolvedO  = isset($_POST['dissolved_oxygen']) && $_POST['dissolved_oxygen'] !== '' ? (float)$_POST['dissolved_oxygen'] : null;
        $notes       = sanitize($_POST['notes'] ?? '');

        if ($batchId <= 0)                  $errors[] = 'Please select a valid batch.';
        if ($feedDate === '')               $errors[] = 'Feed date is required.';
        if ($quantity <= 0)                 $errors[] = 'Quantity must be greater than zero.';
        if ($mortality < 0)                 $errors[] = 'Mortality count cannot be negative.';
        if (!in_array($feedType, $allowedTypes))    $errors[] = 'Invalid feed type.';
        if (!in_array($session, $allowedSessions))  $errors[] = 'Invalid feeding session.';

        if (empty($errors)) {
            try {
                if ($id > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE feeding_logs SET
                            batch_id = :batch_id, feed_date = :feed_date, feed_type = :feed_type,
                            feed_brand = :feed_brand, quantity_kg = :quantity_kg, feeding_session = :feeding_session,
                            mortality_count = :mortality_count, water_temp = :water_temp, ph_level = :ph_level,
                            dissolved_oxygen = :dissolved_oxygen, notes = :notes
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':batch_id' => $batchId, ':feed_date' => $feedDate, ':feed_type' => $feedType,
                        ':feed_brand' => $feedBrand, ':quantity_kg' => $quantity, ':feeding_session' => $session,
                        ':mortality_count' => $mortality, ':water_temp' => $waterTemp, ':ph_level' => $phLevel,
                        ':dissolved_oxygen' => $dissolvedO, ':notes' => $notes, ':id' => $id
                    ]);
                    setFlash('success', 'Feeding log updated successfully.');
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO feeding_logs (
                            batch_id, feed_date, feed_type, feed_brand, quantity_kg, feeding_session,
                            mortality_count, water_temp, ph_level, dissolved_oxygen, notes, recorded_by
                        ) VALUES (
                            :batch_id, :feed_date, :feed_type, :feed_brand, :quantity_kg, :feeding_session,
                            :mortality_count, :water_temp, :ph_level, :dissolved_oxygen, :notes, :recorded_by
                        )
                    ");
                    $stmt->execute([
                        ':batch_id' => $batchId, ':feed_date' => $feedDate, ':feed_type' => $feedType,
                        ':feed_brand' => $feedBrand, ':quantity_kg' => $quantity, ':feeding_session' => $session,
                        ':mortality_count' => $mortality, ':water_temp' => $waterTemp, ':ph_level' => $phLevel,
                        ':dissolved_oxygen' => $dissolvedO, ':notes' => $notes, ':recorded_by' => getCurrentUserId()
                    ]);
                    setFlash('success', 'Feeding log recorded successfully.');
                }
                redirect(BASE_URL . '/pages/feeding.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while saving the feeding log.');
                redirect(BASE_URL . '/pages/feeding.php');
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM feeding_logs WHERE id = :id");
                $stmt->execute([':id' => $id]);
                setFlash('success', 'Feeding log deleted successfully.');
            } catch (PDOException $e) {
                setFlash('error', 'Unable to delete this feeding log.');
            }
        }
        redirect(BASE_URL . '/pages/feeding.php');
    }
}

/* ------------------------------------------------------------
 * FETCH DATA
 * ---------------------------------------------------------- */
$filterBatch = (int)($_GET['batch_id'] ?? 0);

try {
    $batches = $pdo->query("
        SELECT b.id, b.batch_code, p.pond_name, s.common_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
        ORDER BY b.batch_code ASC
    ")->fetchAll();

    $brands = $pdo->query("SELECT DISTINCT feed_brand FROM feed_inventory ORDER BY feed_brand ASC")->fetchAll(PDO::FETCH_COLUMN);

    $sql = "
        SELECT fl.*, b.batch_code, p.pond_name, s.common_name
        FROM feeding_logs fl
        INNER JOIN batches b ON fl.batch_id = b.id
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
    ";
    $params = [];
    if ($filterBatch > 0) {
        $sql .= " WHERE fl.batch_id = :batch_id";
        $params[':batch_id'] = $filterBatch;
    }
    $sql .= " ORDER BY fl.feed_date DESC, fl.id DESC LIMIT 200";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    // Summary (respects filter)
    $totalFeed = 0; $totalMortality = 0;
    foreach ($logs as $log) {
        $totalFeed += (float)$log['quantity_kg'];
        $totalMortality += (int)$log['mortality_count'];
    }
} catch (PDOException $e) {
    $batches = $brands = $logs = [];
    $totalFeed = $totalMortality = 0;
}

function sessionLabel($s) {
    switch ($s) {
        case 'morning':  return 'Morning';
        case 'evening':  return 'Evening';
        case 'full_day': return 'Full Day';
        default:         return ucfirst($s);
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h2>Feeding Logs</h2>
        <p>Record the actual feed dispensed, mortality and water readings for each batch.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addLogBtn">
        <i class="fa-solid fa-plus me-2"></i>Record Feeding
    </button>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <strong>Please fix the following:</strong>
    <ul class="mb-0 mt-1">
        <?php foreach ($errors as $error): ?>
            <li><?= htmlspecialchars($error) ?></li>
        <?php endforeach; ?>
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Summary cards -->
<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon teal"><i class="fa-solid fa-weight-hanging"></i></div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= number_format($totalFeed, 2) ?></div>
                    <div class="stat-label">Total Feed Recorded (kg)</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon rose"><i class="fa-solid fa-skull-crossbones"></i></div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= number_format($totalMortality) ?></div>
                    <div class="stat-label">Total Mortality</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon blue"><i class="fa-solid fa-list-check"></i></div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= count($logs) ?></div>
                    <div class="stat-label">Log Entries</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Batch filter -->
<div class="card mb-4">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-auto"><label class="form-label mb-0 fw-semibold">Filter by batch:</label></div>
            <div class="col-auto">
                <select name="batch_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">All batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= $b['id'] ?>" <?= $filterBatch === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b['batch_code']) ?> — <?= htmlspecialchars($b['pond_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($filterBatch > 0): ?>
            <div class="col-auto">
                <a href="<?= BASE_URL ?>/pages/feeding.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fa-solid fa-xmark me-1"></i>Clear
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card table-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Batch</th>
                    <th>Feed</th>
                    <th>Session</th>
                    <th>Qty (kg)</th>
                    <th>Mortality</th>
                    <th>Recorded By</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                <tr>
                    <td colspan="8" class="text-center py-5 text-muted">
                        <i class="fa-solid fa-clipboard-list fa-2x mb-3 d-block" style="opacity:0.3;"></i>
                        No feeding logs found. Click "Record Feeding" to add one.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= formatDate($log['feed_date']) ?></td>
                        <td>
                            <span class="fw-semibold text-primary"><?= htmlspecialchars($log['batch_code']) ?></span><br>
                            <small class="text-muted"><?= htmlspecialchars($log['common_name'] ?? '') ?></small>
                        </td>
                        <td>
                            <?= htmlspecialchars($log['feed_brand'] ?: '—') ?><br>
                            <small class="text-muted text-capitalize"><?= htmlspecialchars($log['feed_type']) ?></small>
                        </td>
                        <td><span class="badge bg-secondary"><?= sessionLabel($log['feeding_session']) ?></span></td>
                        <td class="fw-semibold"><?= number_format($log['quantity_kg'], 2) ?></td>
                        <td>
                            <?php if ($log['mortality_count'] > 0): ?>
                                <span class="badge bg-danger"><?= $log['mortality_count'] ?></span>
                            <?php else: ?>
                                <span class="text-muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted">System</td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                data-id="<?= $log['id'] ?>"
                                data-batch-id="<?= $log['batch_id'] ?>"
                                data-feed-date="<?= $log['feed_date'] ?>"
                                data-feed-type="<?= htmlspecialchars($log['feed_type']) ?>"
                                data-feed-brand="<?= htmlspecialchars($log['feed_brand'] ?? '') ?>"
                                data-quantity="<?= $log['quantity_kg'] ?>"
                                data-session="<?= htmlspecialchars($log['feeding_session']) ?>"
                                data-mortality="<?= $log['mortality_count'] ?>"
                                data-water-temp="<?= $log['water_temp'] ?? '' ?>"
                                data-ph="<?= $log['ph_level'] ?? '' ?>"
                                data-do="<?= $log['dissolved_oxygen'] ?? '' ?>"
                                data-notes="<?= htmlspecialchars($log['notes'] ?? '') ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>
                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $log['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger confirm-delete">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================================
     ADD / EDIT FEEDING LOG MODAL
     ============================================================ -->
<div class="modal fade" id="logModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold" id="logModalTitle">Record Feeding</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="id" id="log_id" value="">

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Batch <span class="text-danger">*</span></label>
                            <select name="batch_id" id="log_batch" class="form-select" required>
                                <option value="">-- Choose a batch --</option>
                                <?php foreach ($batches as $b): ?>
                                    <option value="<?= $b['id'] ?>">
                                        <?= htmlspecialchars($b['batch_code']) ?> — <?= htmlspecialchars($b['pond_name']) ?> — <?= htmlspecialchars($b['common_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Feed Date <span class="text-danger">*</span></label>
                            <input type="date" name="feed_date" id="log_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Session <span class="text-danger">*</span></label>
                            <select name="feeding_session" id="log_session" class="form-select">
                                <option value="morning">Morning</option>
                                <option value="evening">Evening</option>
                                <option value="full_day" selected>Full Day</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Feed Type <span class="text-danger">*</span></label>
                            <select name="feed_type" id="log_type" class="form-select">
                                <option value="pellet" selected>Pellet</option>
                                <option value="crumble">Crumble</option>
                                <option value="mash">Mash</option>
                                <option value="granule">Granule</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Feed Brand</label>
                            <input type="text" name="feed_brand" id="log_brand" class="form-control" list="brandList" placeholder="e.g. Coppens">
                            <datalist id="brandList">
                                <?php foreach ($brands as $brand): ?>
                                    <option value="<?= htmlspecialchars($brand) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Quantity (kg) <span class="text-danger">*</span></label>
                            <input type="number" name="quantity_kg" id="log_qty" class="form-control" step="0.001" min="0.001" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label">Mortality</label>
                            <input type="number" name="mortality_count" id="log_mortality" class="form-control" min="0" value="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Temp (°C)</label>
                            <input type="number" name="water_temp" id="log_temp" class="form-control" step="0.1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">pH</label>
                            <input type="number" name="ph_level" id="log_ph" class="form-control" step="0.01">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">DO (mg/L)</label>
                            <input type="number" name="dissolved_oxygen" id="log_do" class="form-control" step="0.01">
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" id="log_notes" class="form-control" rows="2" placeholder="Optional observations..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-2"></i><span id="logSubmitText">Save Log</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = new bootstrap.Modal(document.getElementById('logModal'));

    document.getElementById('addLogBtn').addEventListener('click', function () {
        document.getElementById('logModalTitle').textContent = 'Record Feeding';
        document.getElementById('logSubmitText').textContent = 'Save Log';
        document.getElementById('log_id').value = '';
        document.getElementById('log_batch').value = '';
        document.getElementById('log_date').value = new Date().toISOString().split('T')[0];
        document.getElementById('log_session').value = 'full_day';
        document.getElementById('log_type').value = 'pellet';
        document.getElementById('log_brand').value = '';
        document.getElementById('log_qty').value = '';
        document.getElementById('log_mortality').value = '0';
        document.getElementById('log_temp').value = '';
        document.getElementById('log_ph').value = '';
        document.getElementById('log_do').value = '';
        document.getElementById('log_notes').value = '';
        modal.show();
    });

    document.querySelectorAll('.edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('logModalTitle').textContent = 'Edit Feeding Log';
            document.getElementById('logSubmitText').textContent = 'Update Log';
            document.getElementById('log_id').value = btn.dataset.id;
            document.getElementById('log_batch').value = btn.dataset.batchId;
            document.getElementById('log_date').value = btn.dataset.feedDate;
            document.getElementById('log_session').value = btn.dataset.session;
            document.getElementById('log_type').value = btn.dataset.feedType;
            document.getElementById('log_brand').value = btn.dataset.feedBrand;
            document.getElementById('log_qty').value = btn.dataset.quantity;
            document.getElementById('log_mortality').value = btn.dataset.mortality;
            document.getElementById('log_temp').value = btn.dataset.waterTemp;
            document.getElementById('log_ph').value = btn.dataset.ph;
            document.getElementById('log_do').value = btn.dataset.do;
            document.getElementById('log_notes').value = btn.dataset.notes;
            modal.show();
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>