<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Fish Batches';
$errors = [];
$csrf = generateCSRFToken();

/* ------------------------------------------------------------
 * HANDLE FORM ACTIONS
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/batches.php');
    }

    $action = $_POST['action'] ?? '';

    /* ---------- STOCK A NEW BATCH ---------- */
    if ($action === 'stock') {
        $pondId       = (int)($_POST['pond_id'] ?? 0);
        $speciesId    = (int)($_POST['species_id'] ?? 0);
        $stockingDate = sanitize($_POST['stocking_date'] ?? '');
        $initialCount = (int)($_POST['initial_count'] ?? 0);
        $initialWeight = (float)($_POST['initial_avg_weight_g'] ?? 0);
        $notes        = sanitize($_POST['notes'] ?? '');

        if ($pondId <= 0)                    $errors[] = 'Please select a valid pond.';
        if ($speciesId <= 0)                 $errors[] = 'Please select a valid species.';
        if ($stockingDate === '')            $errors[] = 'Stocking date is required.';
        if ($initialCount <= 0)              $errors[] = 'Initial count must be greater than zero.';
        if ($initialWeight <= 0)             $errors[] = 'Initial average weight must be greater than zero.';

        // Check the pond does not already have an active batch
        if ($pondId > 0 && empty($errors)) {
            try {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE pond_id = :pond_id AND status = 'active'");
                $chk->execute([':pond_id' => $pondId]);
                if ($chk->fetchColumn() > 0) {
                    $errors[] = 'This pond already has an active batch. Harvest or terminate it before stocking a new one.';
                }
            } catch (PDOException $e) {
                // continue
            }
        }

        if (empty($errors)) {
            try {
                // Generate a meaningful batch code: PREFIX-YEAR-SEQ
                $spStmt = $pdo->prepare("SELECT scientific_name FROM species WHERE id = :id");
                $spStmt->execute([':id' => $speciesId]);
                $sciName = $spStmt->fetchColumn();
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $sciName), 0, 3));
                $year = date('Y');

                $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE batch_code LIKE :p");
                $cntStmt->execute([':p' => $prefix . '-' . $year . '-%']);
                $seq = $cntStmt->fetchColumn() + 1;
                $batchCode = $prefix . '-' . $year . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);

                $stmt = $pdo->prepare("
                    INSERT INTO batches (
                        batch_code, pond_id, species_id, stocking_date,
                        initial_count, initial_avg_weight_g,
                        current_count, current_avg_weight_g,
                        status, notes, created_by
                    ) VALUES (
                        :batch_code, :pond_id, :species_id, :stocking_date,
                        :initial_count, :initial_avg_weight_g,
                        :current_count, :current_avg_weight_g,
                        'active', :notes, :created_by
                    )
                ");
                $stmt->execute([
                    ':batch_code'          => $batchCode,
                    ':pond_id'             => $pondId,
                    ':species_id'          => $speciesId,
                    ':stocking_date'       => $stockingDate,
                    ':initial_count'       => $initialCount,
                    ':initial_avg_weight_g'=> $initialWeight,
                    ':current_count'       => $initialCount,
                    ':current_avg_weight_g'=> $initialWeight,
                    ':notes'               => $notes,
                    ':created_by'          => getCurrentUserId()
                ]);

                setFlash('success', 'Batch ' . $batchCode . ' stocked successfully.');
                redirect(BASE_URL . '/pages/batches.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while stocking the batch. Please try again.');
                redirect(BASE_URL . '/pages/batches.php');
            }
        }
    }

    /* ---------- UPDATE AN EXISTING BATCH ---------- */
    if ($action === 'update') {
        $id            = (int)($_POST['id'] ?? 0);
        $currentCount  = (int)($_POST['current_count'] ?? 0);
        $currentWeight = (float)($_POST['current_avg_weight_g'] ?? 0);
        $status        = sanitize($_POST['status'] ?? 'active');
        $harvestDate   = sanitize($_POST['harvest_date'] ?? '');
        $harvestWeight = !empty($_POST['harvest_weight_kg']) ? (float)$_POST['harvest_weight_kg'] : null;
        $notes         = sanitize($_POST['notes'] ?? '');

        $allowedStatus = ['active', 'harvested', 'terminated'];

        if ($id <= 0)                    $errors[] = 'Invalid batch.';
        if ($currentCount < 0)           $errors[] = 'Current count cannot be negative.';
        if ($currentWeight <= 0)         $errors[] = 'Current average weight must be greater than zero.';
        if (!in_array($status, $allowedStatus)) $errors[] = 'Invalid status selected.';
        if ($status === 'harvested' && $harvestDate === '') $errors[] = 'Harvest date is required when status is Harvested.';

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE batches SET
                        current_count = :current_count,
                        current_avg_weight_g = :current_avg_weight_g,
                        status = :status,
                        harvest_date = :harvest_date,
                        harvest_weight_kg = :harvest_weight_kg,
                        notes = :notes
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':current_count'       => $currentCount,
                    ':current_avg_weight_g'=> $currentWeight,
                    ':status'              => $status,
                    ':harvest_date'        => $harvestDate ?: null,
                    ':harvest_weight_kg'   => $harvestWeight,
                    ':notes'               => $notes,
                    ':id'                  => $id
                ]);
                setFlash('success', 'Batch updated successfully.');
                redirect(BASE_URL . '/pages/batches.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while updating the batch.');
                redirect(BASE_URL . '/pages/batches.php');
            }
        }
    }

    /* ---------- DELETE A BATCH ---------- */
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM batches WHERE id = :id");
                $stmt->execute([':id' => $id]);
                setFlash('success', 'Batch deleted successfully.');
            } catch (PDOException $e) {
                setFlash('error', 'Unable to delete this batch.');
            }
        }
        redirect(BASE_URL . '/pages/batches.php');
    }
}

/* ------------------------------------------------------------
 * FETCH DATA
 * ---------------------------------------------------------- */
try {
    $ponds = $pdo->query("SELECT id, pond_name FROM ponds WHERE status = 'active' ORDER BY pond_name ASC")->fetchAll();
    $species = $pdo->query("SELECT id, common_name, scientific_name FROM species ORDER BY common_name ASC")->fetchAll();

    $stmt = $pdo->query("
        SELECT b.*, p.pond_name, s.common_name, s.scientific_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
        ORDER BY b.created_at DESC
    ");
    $batches = $stmt->fetchAll();
} catch (PDOException $e) {
    $ponds = $species = $batches = [];
}

/* Helper: status badge */
function batchStatusBadge($status) {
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

<div class="page-header">
    <div>
        <h2>Fish Batches</h2>
        <p>Stock fish into ponds and track each production cycle from stocking to harvest.</p>
    </div>
    <button type="button" class="btn btn-primary" id="stockBatchBtn">
        <i class="fa-solid fa-plus me-2"></i>Stock New Batch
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

<div class="card table-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Batch Code</th>
                    <th>Pond</th>
                    <th>Species</th>
                    <th>Stocked</th>
                    <th>Age (days)</th>
                    <th>Count</th>
                    <th>Avg Weight</th>
                    <th>Est. Biomass</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($batches)): ?>
                <tr>
                    <td colspan="10" class="text-center py-5 text-muted">
                        <i class="fa-solid fa-layer-group fa-2x mb-3 d-block" style="opacity:0.3;"></i>
                        No batches found. Click "Stock New Batch" to begin a production cycle.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                    <?php
                        $biomassKg = ($b['current_count'] * $b['current_avg_weight_g']) / 1000;
                        $stocked = new DateTime($b['stocking_date']);
                        $ageDays = $stocked->diff(new DateTime())->days;
                    ?>
                    <tr>
                        <td class="fw-semibold text-primary"><?= htmlspecialchars($b['batch_code']) ?></td>
                        <td><?= htmlspecialchars($b['pond_name'] ?? '—') ?></td>
                        <td>
                            <?= htmlspecialchars($b['common_name'] ?? '—') ?><br>
                            <small class="text-muted"><em><?= htmlspecialchars($b['scientific_name'] ?? '') ?></em></small>
                        </td>
                        <td><?= formatDate($b['stocking_date']) ?></td>
                        <td><?= $ageDays ?></td>
                        <td><?= number_format($b['current_count']) ?></td>
                        <td><?= number_format($b['current_avg_weight_g'], 1) ?> g</td>
                        <td class="fw-semibold"><?= number_format($biomassKg, 2) ?> kg</td>
                        <td>
                            <span class="badge <?= batchStatusBadge($b['status']) ?>">
                                <?= ucfirst($b['status']) ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <button type="button"
                                class="btn btn-sm btn-outline-primary edit-btn"
                                data-id="<?= $b['id'] ?>"
                                data-batch-code="<?= htmlspecialchars($b['batch_code']) ?>"
                                data-pond-name="<?= htmlspecialchars($b['pond_name'] ?? '') ?>"
                                data-species-name="<?= htmlspecialchars($b['common_name'] ?? '') ?>"
                                data-current-count="<?= $b['current_count'] ?>"
                                data-current-weight="<?= $b['current_avg_weight_g'] ?>"
                                data-status="<?= htmlspecialchars($b['status']) ?>"
                                data-harvest-date="<?= $b['harvest_date'] ?? '' ?>"
                                data-harvest-weight="<?= $b['harvest_weight_kg'] ?? '' ?>"
                                data-notes="<?= htmlspecialchars($b['notes'] ?? '') ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>

                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $b['id'] ?>">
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
     STOCK NEW BATCH MODAL
     ============================================================ -->
<div class="modal fade" id="stockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold"><i class="fa-solid fa-fish me-2 text-primary"></i>Stock New Batch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="stock">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Select Pond <span class="text-danger">*</span></label>
                            <select name="pond_id" class="form-select" required>
                                <option value="">-- Choose a pond --</option>
                                <?php foreach ($ponds as $p): ?>
                                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['pond_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Select Species <span class="text-danger">*</span></label>
                            <select name="species_id" class="form-select" required>
                                <option value="">-- Choose a species --</option>
                                <?php foreach ($species as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['common_name']) ?> (<?= htmlspecialchars($s['scientific_name']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Stocking Date <span class="text-danger">*</span></label>
                            <input type="date" name="stocking_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Number of Fish <span class="text-danger">*</span></label>
                            <input type="number" name="initial_count" class="form-control" min="1" placeholder="e.g. 500" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Avg Weight (g) <span class="text-danger">*</span></label>
                            <input type="number" name="initial_avg_weight_g" class="form-control" step="0.01" min="0.01" placeholder="e.g. 10" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="Optional notes about this batch..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-fish me-2"></i>Stock Batch
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
     UPDATE BATCH MODAL
     ============================================================ -->
<div class="modal fade" id="updateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold"><i class="fa-solid fa-pen me-2 text-primary"></i>Update Batch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="id" id="upd_id">

                    <div class="alert" style="background:#f0fdfa;border:1px solid #99f6e4;color:#115e59;">
                        <strong id="upd_batch_code"></strong> &middot;
                        <span id="upd_pond"></span> &middot;
                        <span id="upd_species"></span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Current Count <span class="text-danger">*</span></label>
                            <input type="number" name="current_count" id="upd_current_count" class="form-control" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Current Avg Weight (g) <span class="text-danger">*</span></label>
                            <input type="number" name="current_avg_weight_g" id="upd_current_weight" class="form-control" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status <span class="text-danger">*</span></label>
                            <select name="status" id="upd_status" class="form-select">
                                <option value="active">Active</option>
                                <option value="harvested">Harvested</option>
                                <option value="terminated">Terminated</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Harvest Date</label>
                            <input type="date" name="harvest_date" id="upd_harvest_date" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Harvest Weight (kg)</label>
                            <input type="number" name="harvest_weight_kg" id="upd_harvest_weight" class="form-control" step="0.01" min="0">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" id="upd_notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-2"></i>Update Batch
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var stockModal = new bootstrap.Modal(document.getElementById('stockModal'));
    var updateModal = new bootstrap.Modal(document.getElementById('updateModal'));

    document.getElementById('stockBatchBtn').addEventListener('click', function () {
        stockModal.show();
    });

    document.querySelectorAll('.edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('upd_id').value = btn.dataset.id;
            document.getElementById('upd_batch_code').textContent = btn.dataset.batchCode;
            document.getElementById('upd_pond').textContent = btn.dataset.pondName;
            document.getElementById('upd_species').textContent = btn.dataset.speciesName;
            document.getElementById('upd_current_count').value = btn.dataset.currentCount;
            document.getElementById('upd_current_weight').value = btn.dataset.currentWeight;
            document.getElementById('upd_status').value = btn.dataset.status;
            document.getElementById('upd_harvest_date').value = btn.dataset.harvestDate;
            document.getElementById('upd_harvest_weight').value = btn.dataset.harvestWeight;
            document.getElementById('upd_notes').value = btn.dataset.notes;
            updateModal.show();
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>