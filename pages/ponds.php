<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Ponds';
$errors = [];
$csrf = generateCSRFToken();

/* ------------------------------------------------------------
 * HANDLE FORM ACTIONS
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/ponds.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id          = (int)($_POST['id'] ?? 0);
        $pondName    = sanitize($_POST['pond_name'] ?? '');
        $pondType    = sanitize($_POST['pond_type'] ?? 'earthen');
        $capacity    = (int)($_POST['fish_capacity'] ?? 0);
        $length      = !empty($_POST['length_m']) ? (float)$_POST['length_m'] : null;
        $width       = !empty($_POST['width_m']) ? (float)$_POST['width_m'] : null;
        $depth       = !empty($_POST['depth_m']) ? (float)$_POST['depth_m'] : null;
        $waterSource = sanitize($_POST['water_source'] ?? '');
        $status      = sanitize($_POST['status'] ?? 'active');
        $notes       = sanitize($_POST['notes'] ?? '');

        // Validate pond_type and status against allowed values
        $allowedTypes = ['earthen', 'concrete', 'tarpaulin', 'plastic'];
        $allowedStatus = ['active', 'inactive', 'under_maintenance'];

        if ($pondName === '')                        $errors[] = 'Pond name is required.';
        if ($capacity <= 0)                          $errors[] = 'Fish capacity must be greater than zero.';
        if (!in_array($pondType, $allowedTypes))     $errors[] = 'Invalid pond type selected.';
        if (!in_array($status, $allowedStatus))      $errors[] = 'Invalid status selected.';

        // Check for duplicate pond name (excluding current record if editing)
        if ($pondName !== '' && empty($errors)) {
            try {
                $checkSql = "SELECT COUNT(*) FROM ponds WHERE pond_name = :name";
                $checkParams = [':name' => $pondName];
                if ($id > 0) {
                    $checkSql .= " AND id != :id";
                    $checkParams[':id'] = $id;
                }
                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute($checkParams);
                if ($checkStmt->fetchColumn() > 0) {
                    $errors[] = 'A pond with this name already exists. Please use a different name.';
                }
            } catch (PDOException $e) {
                // Continue without duplicate check if query fails
            }
        }

        if (empty($errors)) {
            try {
                if ($id > 0) {
                    // UPDATE existing pond
                    $stmt = $pdo->prepare("
                        UPDATE ponds SET
                            pond_name = :pond_name,
                            pond_type = :pond_type,
                            fish_capacity = :fish_capacity,
                            length_m = :length_m,
                            width_m = :width_m,
                            depth_m = :depth_m,
                            water_source = :water_source,
                            status = :status,
                            notes = :notes
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':pond_name'     => $pondName,
                        ':pond_type'     => $pondType,
                        ':fish_capacity' => $capacity,
                        ':length_m'      => $length,
                        ':width_m'       => $width,
                        ':depth_m'       => $depth,
                        ':water_source'  => $waterSource,
                        ':status'        => $status,
                        ':notes'         => $notes,
                        ':id'            => $id
                    ]);
                    setFlash('success', 'Pond updated successfully.');
                } else {
                    // INSERT new pond
                    $stmt = $pdo->prepare("
                        INSERT INTO ponds (
                            pond_name, pond_type, fish_capacity,
                            length_m, width_m, depth_m,
                            water_source, status, notes
                        ) VALUES (
                            :pond_name, :pond_type, :fish_capacity,
                            :length_m, :width_m, :depth_m,
                            :water_source, :status, :notes
                        )
                    ");
                    $stmt->execute([
                        ':pond_name'     => $pondName,
                        ':pond_type'     => $pondType,
                        ':fish_capacity' => $capacity,
                        ':length_m'      => $length,
                        ':width_m'       => $width,
                        ':depth_m'       => $depth,
                        ':water_source'  => $waterSource,
                        ':status'        => $status,
                        ':notes'         => $notes
                    ]);
                    setFlash('success', 'New pond added successfully.');
                }
                redirect(BASE_URL . '/pages/ponds.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while saving pond. Please try again.');
                redirect(BASE_URL . '/pages/ponds.php');
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                // Check if pond has any batches before deleting
                $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE pond_id = :pond_id");
                $checkStmt->execute([':pond_id' => $id]);
                $batchCount = $checkStmt->fetchColumn();

                if ($batchCount > 0) {
                    setFlash('error', 'Cannot delete this pond because it has ' . $batchCount . ' associated batch(es). Remove or reassign the batches first.');
                } else {
                    $stmt = $pdo->prepare("DELETE FROM ponds WHERE id = :id");
                    $stmt->execute([':id' => $id]);
                    setFlash('success', 'Pond deleted successfully.');
                }
            } catch (PDOException $e) {
                setFlash('error', 'Unable to delete this pond due to a database constraint.');
            }
        }
        redirect(BASE_URL . '/pages/ponds.php');
    }
}

/* ------------------------------------------------------------
 * FETCH ALL PONDS
 * ---------------------------------------------------------- */
try {
    $stmt = $pdo->query("SELECT * FROM ponds ORDER BY pond_name ASC");
    $pondsList = $stmt->fetchAll();
} catch (PDOException $e) {
    $pondsList = [];
}

/* Helper: get badge class for status */
function statusBadge($status) {
    switch ($status) {
        case 'active':            return 'bg-success';
        case 'inactive':          return 'bg-secondary';
        case 'under_maintenance': return 'bg-warning text-dark';
        default:                  return 'bg-secondary';
    }
}

/* Helper: get icon for pond type */
function typeIcon($type) {
    switch ($type) {
        case 'earthen':   return 'fa-mound';
        case 'concrete':  return 'fa-building';
        case 'tarpaulin': return 'fa-layer-group';
        case 'plastic':   return 'fa-box';
        default:          return 'fa-water';
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h2>Ponds</h2>
        <p>Manage fish ponds, their capacity, dimensions and operational status.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addPondBtn">
        <i class="fa-solid fa-plus me-2"></i>Add Pond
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
                    <th>#</th>
                    <th>Pond Name</th>
                    <th>Type</th>
                    <th>Capacity</th>
                    <th>Dimensions (L x W x D)</th>
                    <th>Water Source</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pondsList)): ?>
                <tr>
                    <td colspan="8" class="text-center py-5 text-muted">
                        <i class="fa-solid fa-water fa-2x mb-3 d-block" style="opacity:0.3;"></i>
                        No ponds found. Click "Add Pond" to create one.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($pondsList as $index => $pond): ?>
                    <tr>
                        <td class="text-muted"><?= $index + 1 ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($pond['pond_name']) ?></td>
                        <td>
                            <span class="text-capitalize">
                                <i class="fa-solid <?= typeIcon($pond['pond_type']) ?> me-1 text-muted"></i>
                                <?= htmlspecialchars($pond['pond_type']) ?>
                            </span>
                        </td>
                        <td><?= number_format($pond['fish_capacity']) ?> fish</td>
                        <td>
                            <?php if ($pond['length_m'] && $pond['width_m'] && $pond['depth_m']): ?>
                                <?= number_format($pond['length_m'],1) ?>m x <?= number_format($pond['width_m'],1) ?>m x <?= number_format($pond['depth_m'],1) ?>m
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($pond['water_source'] ?: '—') ?></td>
                        <td>
                            <span class="badge <?= statusBadge($pond['status']) ?>">
                                <?= str_replace('_', ' ', ucfirst($pond['status'])) ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <button type="button"
                                class="btn btn-sm btn-outline-primary edit-btn"
                                data-id="<?= $pond['id'] ?>"
                                data-pond-name="<?= htmlspecialchars($pond['pond_name']) ?>"
                                data-pond-type="<?= htmlspecialchars($pond['pond_type']) ?>"
                                data-capacity="<?= $pond['fish_capacity'] ?>"
                                data-length="<?= $pond['length_m'] ?? '' ?>"
                                data-width="<?= $pond['width_m'] ?? '' ?>"
                                data-depth="<?= $pond['depth_m'] ?? '' ?>"
                                data-water-source="<?= htmlspecialchars($pond['water_source'] ?? '') ?>"
                                data-status="<?= htmlspecialchars($pond['status']) ?>"
                                data-notes="<?= htmlspecialchars($pond['notes'] ?? '') ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>

                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $pond['id'] ?>">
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
     ADD / EDIT MODAL
     ============================================================ -->
<div class="modal fade" id="pondModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold" id="modalTitle">Add New Pond</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="id" id="pond_id" value="">

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Pond Name <span class="text-danger">*</span></label>
                            <input type="text" name="pond_name" id="pond_name" class="form-control" placeholder="e.g. Pond A" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Pond Type <span class="text-danger">*</span></label>
                            <select name="pond_type" id="pond_type" class="form-select" required>
                                <option value="earthen">Earthen</option>
                                <option value="concrete">Concrete</option>
                                <option value="tarpaulin">Tarpaulin</option>
                                <option value="plastic">Plastic</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Fish Capacity <span class="text-danger">*</span></label>
                            <input type="number" name="fish_capacity" id="fish_capacity" class="form-control" min="1" placeholder="e.g. 500" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Water Source</label>
                            <input type="text" name="water_source" id="water_source" class="form-control" placeholder="e.g. Borehole">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" id="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="under_maintenance">Under Maintenance</option>
                            </select>
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary mb-3">Dimensions (optional)</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Length (m)</label>
                            <input type="number" name="length_m" id="length_m" class="form-control" step="0.01" min="0" placeholder="e.g. 20.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Width (m)</label>
                            <input type="number" name="width_m" id="width_m" class="form-control" step="0.01" min="0" placeholder="e.g. 10.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Depth (m)</label>
                            <input type="number" name="depth_m" id="depth_m" class="form-control" step="0.01" min="0" placeholder="e.g. 1.20">
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" id="notes" class="form-control" rows="2" placeholder="Any additional notes about this pond..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-2"></i><span id="submitBtnText">Save Pond</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('pondModal');
    var modal = new bootstrap.Modal(modalEl);

    // Open modal for ADD
    document.getElementById('addPondBtn').addEventListener('click', function () {
        document.getElementById('modalTitle').textContent = 'Add New Pond';
        document.getElementById('submitBtnText').textContent = 'Save Pond';
        document.getElementById('pond_id').value = '';
        document.getElementById('pond_name').value = '';
        document.getElementById('pond_type').value = 'earthen';
        document.getElementById('fish_capacity').value = '';
        document.getElementById('water_source').value = '';
        document.getElementById('status').value = 'active';
        document.getElementById('length_m').value = '';
        document.getElementById('width_m').value = '';
        document.getElementById('depth_m').value = '';
        document.getElementById('notes').value = '';
        modal.show();
    });

    // Open modal for EDIT
    document.querySelectorAll('.edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('modalTitle').textContent = 'Edit Pond';
            document.getElementById('submitBtnText').textContent = 'Update Pond';
            document.getElementById('pond_id').value = btn.dataset.id;
            document.getElementById('pond_name').value = btn.dataset.pondName;
            document.getElementById('pond_type').value = btn.dataset.pondType;
            document.getElementById('fish_capacity').value = btn.dataset.capacity;
            document.getElementById('water_source').value = btn.dataset.waterSource;
            document.getElementById('status').value = btn.dataset.status;
            document.getElementById('length_m').value = btn.dataset.length;
            document.getElementById('width_m').value = btn.dataset.width;
            document.getElementById('depth_m').value = btn.dataset.depth;
            document.getElementById('notes').value = btn.dataset.notes;
            modal.show();
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>