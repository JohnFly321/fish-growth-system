<?php
$baseUrl = '/fish-growth-system';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="An overview of Fish Growth System for managing aquaculture records and reviewing production performance.">
    <title>About - Fish Growth System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= $baseUrl ?>/assets/css/style.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; background: #f1f5f9; }
        .about-wrap { width: min(100% - 32px, 1040px); margin: 0 auto; padding: 48px 0; }
        .about-hero { padding: clamp(28px, 6vw, 56px); border-radius: 22px; background: linear-gradient(135deg, #0f172a, #134e4a); color: #fff; }
        .about-hero h1 { max-width: 700px; font-size: clamp(2.2rem, 5vw, 3.8rem); font-weight: 800; letter-spacing: -.04em; }
        .about-hero p { max-width: 720px; color: #d3e6e5; font-size: 1.05rem; line-height: 1.75; }
        .about-card { height: 100%; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; background: #fff; }
        .about-card i { color: #0f766e; font-size: 1.25rem; }
        .about-card h2 { margin: 16px 0 8px; font-size: 1.1rem; font-weight: 700; }
        .about-card p, .about-note { color: #64748b; line-height: 1.7; }
    </style>
</head>
<body>
    <main class="about-wrap">
        <section class="about-hero">
            <p class="text-uppercase small fw-bold mb-3">About Fish Growth System</p>
            <h1>Farm records and growth insights in one workspace.</h1>
            <p class="mt-3 mb-4">
                Fish Growth System helps farm teams manage ponds, fish batches, feeding activity,
                and production reports. Employees record day-to-day operations, while administrators
                manage user access.
            </p>
            <a class="btn btn-light fw-bold" href="<?= $baseUrl ?>/auth/login.php">Sign in to the system</a>
        </section>

        <section class="row g-3 mt-4" aria-label="System capabilities">
            <div class="col-md-6 col-lg-4">
                <article class="about-card">
                    <i class="fa-solid fa-water" aria-hidden="true"></i>
                    <h2>Farm records</h2>
                    <p class="mb-0">Organize ponds, fish species, and production batches with their operational details.</p>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="about-card">
                    <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                    <h2>Daily activity</h2>
                    <p class="mb-0">Record feeding and mortality activity to keep batch history together.</p>
                </article>
            </div>
            <div class="col-md-6 col-lg-4">
                <article class="about-card">
                    <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
                    <h2>Performance reports</h2>
                    <p class="mb-0">Review growth, feed consumption, and feed conversion ratio using the recorded data.</p>
                </article>
            </div>
        </section>

        <p class="about-note mt-4 mb-0">
            Feed-ration values are estimates based on recorded batch data and configured species parameters.
            Review calculations alongside farm conditions and professional guidance.
        </p>
    </main>
</body>
</html>
