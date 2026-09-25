<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Fish Species';
$errors = [];
$csrf = generateCSRFToken();

/* ------------------------------------------------------------
 * HANDLE FORM ACTIONS: save (add/update) and delete
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/species.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id                 = (int)($_POST['id'] ?? 0);
        $scientificName     = sanitize($_POST['scientific_name'] ?? '');
        $commonName         = sanitize($_POST['common_name'] ?? '');
        $description        = sanitize($_POST['description'] ?? '');
        $juvenileRate       = (float)($_POST['juvenile_feeding_rate'] ?? 0);
        $growerRate         = (float)($_POST['grower_feeding_rate'] ?? 0);
        $adultRate          = (float)($_POST['adult_feeding_rate'] ?? 0);
        $protein            = (float)($_POST['protein_requirement'] ?? 0);
        $tempMin            = (float)($_POST['optimal_temp_min'] ?? 24);
        $tempMax            = (float)($_POST['optimal_temp_max'] ?? 30);
        $growthCoef         = (float)($_POST['growth_coefficient'] ?? 0.8);
        $maxWeight          = (float)($_POST['max_weight_kg'] ?? 2);
        $juvenileMax        = (float)($_POST['juvenile_max_g'] ?? 50);
        $growerMax          = (float)($_POST['grower_max_g'] ?? 300);

        // Validation
        if ($scientificName === '') $errors[] = 'Scientific name is required.';
        if ($commonName === '')     $errors[] = 'Common name is required.';
        if ($juvenileRate <= 0)     $errors[] = 'Juvenile feeding rate must be greater than zero.';
        if ($growerRate <= 0)       $errors[] = 'Grower feeding rate must be greater than zero.';
        if ($adultRate <= 0)        $errors[] = 'Adult feeding rate must be greater than zero.';
        if ($protein <= 0)          $errors[] = 'Protein requirement must be greater than zero.';
        if ($tempMin >= $tempMax)   $errors[] = 'Minimum temperature must be less than maximum temperature.';

        if (empty($errors)) {
            try {
                if ($id > 0) {
                    // UPDATE existing species
                    $stmt = $pdo->prepare("
                        UPDATE species SET
                            scientific_name = :scientific_name,
                            common_name = :common_name,
                            description = :description,
                            juvenile_feeding_rate = :juvenile_feeding_rate,
                            grower_feeding_rate = :grower_feeding_rate,
                            adult_feeding_rate = :adult_feeding_rate,
                            protein_requirement = :protein_requirement,
                            optimal_temp_min = :optimal_temp_min,
                            optimal_temp_max = :optimal_temp_max,
                            growth_coefficient = :growth_coefficient,
                            max_weight_kg = :max_weight_kg,
                            juvenile_max_g = :juvenile_max_g,
                            grower_max_g = :grower_max_g
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':scientific_name'       => $scientificName,
                        ':common_name'           => $commonName,
                        ':description'           => $description,
                        ':juvenile_feeding_rate' => $juvenileRate,
                        ':grower_feeding_rate'   => $growerRate,
                        ':adult_feeding_rate'    => $adultRate,
                        ':protein_requirement'   => $protein,
                        ':optimal_temp_min'      => $tempMin,
                        ':optimal_temp_max'      => $tempMax,
                        ':growth_coefficient'    => $growthCoef,
                        ':max_weight_kg'         => $maxWeight,
                        ':juvenile_max_g'        => $juvenileMax,
                        ':grower_max_g'          => $growerMax,
                        ':id'                    => $id
                    ]);
                    setFlash('success', 'Species updated successfully.');
                } else {
                    // INSERT new species
                    $stmt = $pdo->prepare("
                        INSERT INTO species (
                            scientific_name, common_name, description,
                            juvenile_feeding_rate, grower_feeding_rate, adult_feeding_rate,
                            protein_requirement, optimal_temp_min, optimal_temp_max,
                            growth_coefficient, max_weight_kg, juvenile_max_g, grower_max_g
                        ) VALUES (
                            :scientific_name, :common_name, :description,
                            :juvenile_feeding_rate, :grower_feeding_rate, :adult_feeding_rate,
                            :protein_requirement, :optimal_temp_min, :optimal_temp_max,
                            :growth_coefficient, :max_weight_kg, :juvenile_max_g, :grower_max_g
                        )
                    ");
                    $stmt->execute([
                        ':scientific_name'       => $scientificName,
                        ':common_name'           => $commonName,
                        ':description'           => $description,
                        ':juvenile_feeding_rate' => $juvenileRate,
                        ':grower_feeding_rate'   => $growerRate,
                        ':adult_feeding_rate'    => $adultRate,
                        ':protein_requirement'   => $protein,
                        ':optimal_temp_min'      => $tempMin,
                        ':optimal_temp_max'      => $tempMax,
                        ':growth_coefficient'    => $growthCoef,
                        ':max_weight_kg'         => $maxWeight,
                        ':juvenile_max_g'        => $juvenileMax,
                        ':grower_max_g'          => $growerMax
                    ]);
                    setFlash('success', 'New species added successfully.');
                }
                redirect(BASE_URL . '/pages/species.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while saving species. Please try again.');
                redirect(BASE_URL . '/pages/species.php');
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM species WHERE id = :id");
                $stmt->execute([':id' => $id]);
                setFlash('success', 'Species deleted successfully.');
            } catch (PDOException $e) {
                // Foreign key RESTRICT will trigger this if the species is used in a batch
                setFlash('error', 'Cannot delete this species because it is linked to an existing fish batch.');
            }
        }
        redirect(BASE_URL . '/pages/species.php');
    }
}

/* ------------------------------------------------------------
 * FETCH ALL SPECIES
 * ---------------------------------------------------------- */
try {
    $stmt = $pdo->query("SELECT * FROM species ORDER BY common_name ASC");
    $speciesList = $stmt->fetchAll();
} catch (PDOException $e) {
    $speciesList = [];
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h2>Fish Species</h2>
        <p>Manage species, feeding rates and growth parameters used by the ration calculator.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addSpeciesBtn">
        <i class="fa-solid fa-plus me-2"></i>Add Species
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
                    <th>Common Name</th>
                    <th>Scientific Name</th>
                    <th>Feeding Rate (J / G / A)</th>
                    <th>Protein %</th>
                    <th>Temp Range (°C)</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($speciesList)): ?>
                <tr>
                    <td colspan="7" class="text-center py-5 text-muted">
                        <i class="fa-solid fa-fish fa-2x mb-3 d-block" style="opacity:0.3;"></i>
                        No species found. Click "Add Species" to create one.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($speciesList as $index => $sp): ?>
                    <tr>
                        <td class="text-muted"><?= $index + 1 ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($sp['common_name']) ?></td>
                        <td><em class="text-muted"><?= htmlspecialchars($sp['scientific_name']) ?></em></td>
                        <td>
                            <span class="badge bg-primary-light text-primary" style="background:#ccfbf1;">
                                <?= number_format($sp['juvenile_feeding_rate'],1) ?>%
                            </span>
                            <span class="badge" style="background:#e0f2fe;color:#0284c7;">
                                <?= number_format($sp['grower_feeding_rate'],1) ?>%
                            </span>
                            <span class="badge" style="background:#fef3c7;color:#d97706;">
                                <?= number_format($sp['adult_feeding_rate'],1) ?>%
                            </span>
                        </td>
                        <td><?= number_format($sp['protein_requirement'],1) ?>%</td>
                        <td><?= number_format($sp['optimal_temp_min'],1) ?> – <?= number_format($sp['optimal_temp_max'],1) ?></td>
                        <td class="text-end">
                            <button type="button"
                                class="btn btn-sm btn-outline-primary edit-btn"
                                data-id="<?= $sp['id'] ?>"
                                data-scientific-name="<?= htmlspecialchars($sp['scientific_name']) ?>"
                                data-common-name="<?= htmlspecialchars($sp['common_name']) ?>"
                                data-description="<?= htmlspecialchars($sp['description'] ?? '') ?>"
                                data-juv-rate="<?= $sp['juvenile_feeding_rate'] ?>"
                                data-grow-rate="<?= $sp['grower_feeding_rate'] ?>"
                                data-adult-rate="<?= $sp['adult_feeding_rate'] ?>"
                                data-protein="<?= $sp['protein_requirement'] ?>"
                                data-temp-min="<?= $sp['optimal_temp_min'] ?>"
                                data-temp-max="<?= $sp['optimal_temp_max'] ?>"
                                data-growth-coef="<?= $sp['growth_coefficient'] ?>"
                                data-max-weight="<?= $sp['max_weight_kg'] ?>"
                                data-juv-max="<?= $sp['juvenile_max_g'] ?>"
                                data-grow-max="<?= $sp['grower_max_g'] ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>

                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $sp['id'] ?>">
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
     ADD / EDIT MODAL (single reusable form)
     ============================================================ -->
<div class="modal fade" id="speciesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold" id="modalTitle">Add New Species</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="id" id="species_id" value="">

                    <h6 class="fw-bold text-primary mb-3">Basic Information</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Common Name <span class="text-danger">*</span></label>
                            <input type="text" name="common_name" id="common_name" class="form-control" placeholder="e.g. African Catfish" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Scientific Name <span class="text-danger">*</span></label>
                            <input type="text" name="scientific_name" id="scientific_name" class="form-control" placeholder="e.g. Clarias gariepinus" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" id="description" class="form-control" rows="2" placeholder="Brief description of the species..."></textarea>
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary mb-3">Feeding Rates (% of body weight per day)</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Juvenile Rate <span class="text-danger">*</span></label>
                            <input type="number" name="juvenile_feeding_rate" id="juvenile_feeding_rate" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Grower Rate <span class="text-danger">*</span></label>
                            <input type="number" name="grower_feeding_rate" id="grower_feeding_rate" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Adult Rate <span class="text-danger">*</span></label>
                            <input type="number" name="adult_feeding_rate" id="adult_feeding_rate" class="form-control" step="0.01" min="0" required>
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary mb-3">Nutrition and Environment</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Protein Requirement (%) <span class="text-danger">*</span></label>
                            <input type="number" name="protein_requirement" id="protein_requirement" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Min Temp (°C)</label>
                            <input type="number" name="optimal_temp_min" id="optimal_temp_min" class="form-control" step="0.1" value="24">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Max Temp (°C)</label>
                            <input type="number" name="optimal_temp_max" id="optimal_temp_max" class="form-control" step="0.1" value="30">
                        </div>
                    </div>

                    <h6 class="fw-bold text-primary mb-3">Growth Parameters</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Growth Coefficient (k)</label>
                            <input type="number" name="growth_coefficient" id="growth_coefficient" class="form-control" step="0.0001" value="0.8">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Weight (kg)</label>
                            <input type="number" name="max_weight_kg" id="max_weight_kg" class="form-control" step="0.001" value="2">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Juvenile Max (g)</label>
                            <input type="number" name="juvenile_max_g" id="juvenile_max_g" class="form-control" step="0.01" value="50">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Grower Max (g)</label>
                            <input type="number" name="grower_max_g" id="grower_max_g" class="form-control" step="0.01" value="300">
                        </div>
                    </div>
                </div>

                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-2"></i><span id="submitBtnText">Save Species</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('speciesModal');
    var modal = new bootstrap.Modal(modalEl);

    var fields = [
        'common_name', 'scientific_name', 'description',
        'juvenile_feeding_rate', 'grower_feeding_rate', 'adult_feeding_rate',
        'protein_requirement', 'optimal_temp_min', 'optimal_temp_max',
        'growth_coefficient', 'max_weight_kg', 'juvenile_max_g', 'grower_max_g'
    ];

    // Open modal for ADD
    document.getElementById('addSpeciesBtn').addEventListener('click', function () {
        document.getElementById('modalTitle').textContent = 'Add New Species';
        document.getElementById('submitBtnText').textContent = 'Save Species';
        document.getElementById('species_id').value = '';

        fields.forEach(function (f) {
            var el = document.getElementById(f);
            if (el.tagName === 'TEXTAREA') {
                el.value = '';
            } else if (el.type === 'number') {
                // reset to default attribute value if present
                el.value = el.defaultValue;
            } else {
                el.value = '';
            }
        });

        modal.show();
    });

    // Open modal for EDIT
    document.querySelectorAll('.edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('modalTitle').textContent = 'Edit Species';
            document.getElementById('submitBtnText').textContent = 'Update Species';
            document.getElementById('species_id').value = btn.dataset.id;

            document.getElementById('common_name').value = btn.dataset.commonName;
            document.getElementById('scientific_name').value = btn.dataset.scientificName;
            document.getElementById('description').value = btn.dataset.description;
            document.getElementById('juvenile_feeding_rate').value = btn.dataset.juvRate;
            document.getElementById('grower_feeding_rate').value = btn.dataset.growRate;
            document.getElementById('adult_feeding_rate').value = btn.dataset.adultRate;
            document.getElementById('protein_requirement').value = btn.dataset.protein;
            document.getElementById('optimal_temp_min').value = btn.dataset.tempMin;
            document.getElementById('optimal_temp_max').value = btn.dataset.tempMax;
            document.getElementById('growth_coefficient').value = btn.dataset.growthCoef;
            document.getElementById('max_weight_kg').value = btn.dataset.maxWeight;
            document.getElementById('juvenile_max_g').value = btn.dataset.juvMax;
            document.getElementById('grower_max_g').value = btn.dataset.growMax;

            modal.show();
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>