<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Feed Ration Calculator';
$errors = [];
$csrf = generateCSRFToken();

/* Feeding session split: 60% morning, 40% evening (standard aquaculture practice) */
define('MORNING_PORTION', 0.60);
define('EVENING_PORTION', 0.40);

/* ------------------------------------------------------------
 * HANDLE CALCULATION (Post / Redirect / Get)
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/calculator.php');
    }

    if (($_POST['action'] ?? '') === 'calculate') {
        $batchId   = (int)($_POST['batch_id'] ?? 0);
        $waterTemp = isset($_POST['water_temp']) && $_POST['water_temp'] !== '' ? (float)$_POST['water_temp'] : null;

        if ($batchId <= 0) {
            $errors[] = 'Please select a valid fish batch.';
        }

        if (empty($errors)) {
            try {
                // Fetch batch together with its species parameters
                $stmt = $pdo->prepare("
                    SELECT b.id AS batch_id, b.batch_code, b.current_count, b.current_avg_weight_g,
                           s.id AS species_id, s.common_name, s.scientific_name,
                           s.juvenile_feeding_rate, s.grower_feeding_rate, s.adult_feeding_rate,
                           s.protein_requirement, s.optimal_temp_min, s.optimal_temp_max,
                           s.juvenile_max_g, s.grower_max_g
                    FROM batches b
                    INNER JOIN species s ON b.species_id = s.id
                    WHERE b.id = :batch_id AND b.status = 'active'
                ");
                $stmt->execute([':batch_id' => $batchId]);
                $data = $stmt->fetch();

                if (!$data) {
                    $errors[] = 'Selected batch was not found or is not active.';
                } else {
                    /* ---------- STEP 1: Estimate biomass ---------- */
                    $biomassKg = ($data['current_count'] * $data['current_avg_weight_g']) / 1000;

                    /* ---------- STEP 2: Determine growth stage ---------- */
                    $avgWeight = (float)$data['current_avg_weight_g'];
                    if ($avgWeight <= (float)$data['juvenile_max_g']) {
                        $stage = 'juvenile';
                        $baseRate = (float)$data['juvenile_feeding_rate'];
                    } elseif ($avgWeight <= (float)$data['grower_max_g']) {
                        $stage = 'grower';
                        $baseRate = (float)$data['grower_feeding_rate'];
                    } else {
                        $stage = 'adult';
                        $baseRate = (float)$data['adult_feeding_rate'];
                    }

                    /* ---------- STEP 3: Temperature adjustment ---------- */
                    $adjustedRate = $baseRate;
                    $tempNote = 'No water temperature supplied — full feeding rate applied.';
                    $tempAdjusted = false;

                    if ($waterTemp !== null) {
                        if ($waterTemp < (float)$data['optimal_temp_min']) {
                            $adjustedRate = $baseRate * 0.85;
                            $tempNote = 'Water temperature is below the optimal range. Feeding rate reduced by 15% (slower metabolism).';
                            $tempAdjusted = true;
                        } elseif ($waterTemp > (float)$data['optimal_temp_max']) {
                            $adjustedRate = $baseRate * 0.80;
                            $tempNote = 'Water temperature is above the optimal range. Feeding rate reduced by 20% (heat stress and lower oxygen).';
                            $tempAdjusted = true;
                        } else {
                            $tempNote = 'Water temperature is within the optimal range. Full feeding rate applied.';
                        }
                    }

                    /* ---------- STEP 4: Compute rations ---------- */
                    $dailyRation   = $biomassKg * ($adjustedRate / 100);
                    $morningRation = $dailyRation * MORNING_PORTION;
                    $eveningRation = $dailyRation * EVENING_PORTION;

                    /* ---------- STEP 5: Save to feed_rations ---------- */
                    $save = $pdo->prepare("
                        INSERT INTO feed_rations (
                            batch_id, ration_date, estimated_biomass_kg, growth_stage,
                            feeding_rate_percent, daily_ration_kg, morning_ration_kg, evening_ration_kg,
                            water_temp
                        ) VALUES (
                            :batch_id, :ration_date, :estimated_biomass_kg, :growth_stage,
                            :feeding_rate_percent, :daily_ration_kg, :morning_ration_kg, :evening_ration_kg,
                            :water_temp
                        )
                    ");
                    $save->execute([
                        ':batch_id'             => $batchId,
                        ':ration_date'          => date('Y-m-d'),
                        ':estimated_biomass_kg' => $biomassKg,
                        ':growth_stage'         => $stage,
                        ':feeding_rate_percent' => $adjustedRate,
                        ':daily_ration_kg'      => $dailyRation,
                        ':morning_ration_kg'    => $morningRation,
                        ':evening_ration_kg'    => $eveningRation,
                        ':water_temp'           => $waterTemp
                    ]);

                    /* ---------- Build result for display ---------- */
                    $_SESSION['calc_result'] = [
                        'batch_code'      => $data['batch_code'],
                        'species_name'    => $data['common_name'],
                        'count'           => $data['current_count'],
                        'avg_weight'      => $avgWeight,
                        'biomass'         => $biomassKg,
                        'stage'           => $stage,
                        'base_rate'       => $baseRate,
                        'adjusted_rate'   => $adjustedRate,
                        'temp_note'       => $tempNote,
                        'temp_adjusted'   => $tempAdjusted,
                        'protein'         => $data['protein_requirement'],
                        'daily_ration'    => $dailyRation,
                        'morning_ration'  => $morningRation,
                        'evening_ration'  => $eveningRation,
                        'calculated_at'   => date('d M Y, h:i A')
                    ];

                    setFlash('success', 'Feed ration calculated and saved successfully.');
                    redirect(BASE_URL . '/pages/calculator.php');
                }
            } catch (PDOException $e) {
                setFlash('error', 'A database error occurred while calculating the ration.');
                redirect(BASE_URL . '/pages/calculator.php');
            }
        }
    }
}

/* ------------------------------------------------------------
 * FETCH DATA FOR DISPLAY
 * ---------------------------------------------------------- */
$result = null;
if (isset($_SESSION['calc_result'])) {
    $result = $_SESSION['calc_result'];
    unset($_SESSION['calc_result']);
}

try {
    $batches = $pdo->query("
        SELECT b.id, b.batch_code, b.current_count, b.current_avg_weight_g,
               p.pond_name, s.common_name
        FROM batches b
        LEFT JOIN ponds p ON b.pond_id = p.id
        LEFT JOIN species s ON b.species_id = s.id
        WHERE b.status = 'active'
        ORDER BY b.batch_code ASC
    ")->fetchAll();

    $history = $pdo->query("
        SELECT fr.ration_date, fr.growth_stage, fr.estimated_biomass_kg,
               fr.feeding_rate_percent, fr.daily_ration_kg, fr.morning_ration_kg,
               fr.evening_ration_kg, b.batch_code
        FROM feed_rations fr
        INNER JOIN batches b ON fr.batch_id = b.id
        ORDER BY fr.calculated_at DESC
        LIMIT 10
    ")->fetchAll();
} catch (PDOException $e) {
    $batches = $history = [];
}

/* Helper: stage badge colour */
function stageBadge($stage) {
    switch ($stage) {
        case 'juvenile': return 'bg-success';
        case 'grower':   return 'bg-info text-dark';
        case 'adult':    return 'bg-warning text-dark';
        default:         return 'bg-secondary';
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h2>Feed Ration Calculator</h2>
        <p>Compute the optimal daily feed for a batch based on biomass, growth stage and water temperature.</p>
    </div>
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

<?php if (empty($batches)): ?>
<div class="alert alert-warning">
    <i class="fa-solid fa-triangle-exclamation me-2"></i>
    There are no active fish batches. Please
    <a href="<?= BASE_URL ?>/pages/batches.php" class="alert-link">stock a batch</a>
    before using the calculator.
</div>
<?php endif; ?>

<div class="row g-4">
    <!-- ---------- Calculator Form ---------- -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <i class="fa-solid fa-calculator me-2 text-primary"></i>Ration Inputs
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="calculate">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                    <div class="mb-3">
                        <label class="form-label">Select Active Batch <span class="text-danger">*</span></label>
                        <select name="batch_id" class="form-select" required>
                            <option value="">-- Choose a batch --</option>
                            <?php foreach ($batches as $b): ?>
                                <option value="<?= $b['id'] ?>">
                                    <?= htmlspecialchars($b['batch_code']) ?> — <?= htmlspecialchars($b['pond_name']) ?> — <?= htmlspecialchars($b['common_name']) ?> (<?= number_format($b['current_count']) ?> fish)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <hr class="my-4">
                    <p class="text-muted small mb-3">
                        <i class="fa-solid fa-flask me-1"></i>
                        Water temperature is optional but improves accuracy.
                    </p>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Water Temperature (°C)</label>
                            <input type="number" name="water_temp" class="form-control" step="0.1" placeholder="e.g. 27">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mt-4">
                        <i class="fa-solid fa-bolt me-2"></i>Calculate Feed Ration
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- ---------- Result ---------- -->
    <div class="col-lg-7">
        <?php if ($result): ?>
        <div class="card h-100" style="border:2px solid var(--primary);">
            <div class="card-header d-flex justify-content-between align-items-center" style="background:var(--primary-light);">
                <span class="fw-bold text-primary">
                    <i class="fa-solid fa-circle-check me-2"></i>Ration Result — <?= htmlspecialchars($result['batch_code']) ?>
                </span>
                <small class="text-muted"><?= htmlspecialchars($result['calculated_at']) ?></small>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded-3 text-center" style="background:#f0fdfa;">
                            <div class="stat-value" style="font-size:24px;"><?= number_format($result['biomass'], 2) ?></div>
                            <div class="stat-label">Biomass (kg)</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded-3 text-center" style="background:#f0fdfa;">
                            <span class="badge <?= stageBadge($result['stage']) ?>" style="font-size:16px;padding:8px 14px;">
                                <?= ucfirst($result['stage']) ?>
                            </span>
                            <div class="stat-label mt-2">Growth Stage</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="p-3 rounded-3 text-center" style="background:#f0fdfa;">
                            <div class="stat-value" style="font-size:24px;"><?= number_format($result['adjusted_rate'], 2) ?>%</div>
                            <div class="stat-label">Feeding Rate</div>
                        </div>
                    </div>
                </div>

                <div class="text-center p-4 rounded-4 mb-4" style="background:linear-gradient(135deg,var(--primary),var(--secondary));color:#fff;">
                    <div style="font-size:14px;opacity:0.9;">Recommended Daily Ration</div>
                    <div style="font-size:44px;font-weight:800;line-height:1.1;">
                        <?= number_format($result['daily_ration'], 2) ?> kg
                    </div>
                    <div style="font-size:13px;opacity:0.85;">
                        for <?= number_format($result['count']) ?> <?= htmlspecialchars($result['species_name']) ?>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <div class="border rounded-3 p-3 text-center">
                            <i class="fa-solid fa-sun text-warning mb-2"></i>
                            <div class="fw-bold" style="font-size:20px;"><?= number_format($result['morning_ration'], 2) ?> kg</div>
                            <div class="stat-label">Morning (60%)</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="border rounded-3 p-3 text-center">
                            <i class="fa-solid fa-moon text-primary mb-2"></i>
                            <div class="fw-bold" style="font-size:20px;"><?= number_format($result['evening_ration'], 2) ?> kg</div>
                            <div class="stat-label">Evening (40%)</div>
                        </div>
                    </div>
                </div>

                <div class="alert mb-3" style="background:#fefce8;border:1px solid #fde047;color:#854d0e;">
                    <i class="fa-solid fa-temperature-half me-2"></i><?= htmlspecialchars($result['temp_note']) ?>
                </div>

                <div class="alert mb-0" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;">
                    <i class="fa-solid fa-seedling me-2"></i>
                    Use feed with at least <strong><?= number_format($result['protein'], 0) ?>% crude protein</strong>
                    for this <?= htmlspecialchars($result['stage']) ?> stage.
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="card h-100">
            <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5">
                <i class="fa-solid fa-scale-balanced fa-3x mb-3" style="color:#cbd5e1;"></i>
                <h5 class="fw-bold">Ready to Calculate</h5>
                <p class="text-muted mb-0" style="max-width:380px;">
                    Select an active batch and optionally add the water temperature, then click
                    <strong>Calculate Feed Ration</strong>. The result will appear here with a full breakdown.
                </p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ---------- Calculation History ---------- -->
<div class="card table-card mt-4">
    <div class="card-header">
        <i class="fa-solid fa-clock-rotate-left me-2 text-primary"></i>Recent Calculations
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Batch</th>
                    <th>Stage</th>
                    <th>Biomass (kg)</th>
                    <th>Rate (%)</th>
                    <th>Daily (kg)</th>
                    <th>Morning (kg)</th>
                    <th>Evening (kg)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">No calculations yet.</td>
                </tr>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?= formatDate($h['ration_date']) ?></td>
                        <td class="fw-semibold text-primary"><?= htmlspecialchars($h['batch_code']) ?></td>
                        <td><span class="badge <?= stageBadge($h['growth_stage']) ?>"><?= ucfirst($h['growth_stage']) ?></span></td>
                        <td><?= number_format($h['estimated_biomass_kg'], 2) ?></td>
                        <td><?= number_format($h['feeding_rate_percent'], 2) ?></td>
                        <td class="fw-semibold"><?= number_format($h['daily_ration_kg'], 2) ?></td>
                        <td><?= number_format($h['morning_ration_kg'], 2) ?></td>
                        <td><?= number_format($h['evening_ration_kg'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>