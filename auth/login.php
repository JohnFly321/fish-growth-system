<?php
require_once __DIR__ . '/../config/database.php';

if (isLoggedIn()) {
    redirect(BASE_URL . '/pages/dashboard.php');
}

$pageTitle = 'Login';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!verifyCSRFToken($csrfToken)) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '') {
            $errors[] = 'Username is required.';
        }

        if ($password === '') {
            $errors[] = 'Password is required.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    SELECT id, username, password, full_name, role, is_active
                    FROM users
                    WHERE username = :username
                    LIMIT 1
                ");
                $stmt->execute([
                    ':username' => $username
                ]);

                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    if ((int)$user['is_active'] !== 1) {
                        $errors[] = 'Your account is currently inactive. Please contact the administrator.';
                    } else {
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['logged_in_at'] = date('Y-m-d H:i:s');

                        $updateStmt = $pdo->prepare("
                            UPDATE users
                            SET last_login = NOW()
                            WHERE id = :id
                        ");
                        $updateStmt->execute([
                            ':id' => $user['id']
                        ]);

                        setFlash('success', 'Welcome back, ' . $user['full_name'] . '.');
                        redirect(BASE_URL . '/pages/dashboard.php');
                    }
                } else {
                    $errors[] = 'Invalid username or password.';
                }
            } catch (PDOException $e) {
                $errors[] = 'Login failed due to a system error. Please try again.';
            }
        }
    }
}

$flash = getFlash();

function getAlertClass($type) {
    switch ($type) {
        case 'success':
            return 'success';
        case 'error':
            return 'danger';
        case 'warning':
            return 'warning';
        case 'info':
            return 'info';
        default:
            return 'secondary';
    }
}

$csrf = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> - Fish Growth System</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --primary: #0f766e;
            --primary-dark: #115e59;
            --primary-light: #ccfbf1;
            --dark: #0f172a;
            --muted: #64748b;
            --bg: #f8fafc;
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(20, 184, 166, 0.20), transparent 35%),
                radial-gradient(circle at bottom right, rgba(14, 165, 233, 0.18), transparent 35%),
                linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
        }

        .login-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        .login-card {
            width: 100%;
            max-width: 1050px;
            border: 0;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(15, 23, 42, 0.16);
            background: #ffffff;
        }

        .brand-panel {
            background:
                linear-gradient(145deg, rgba(15, 118, 110, 0.96), rgba(14, 165, 233, 0.88)),
                url("https://images.unsplash.com/photo-1524704654690-b56c05c78a00?auto=format&fit=crop&w=1200&q=80");
            background-size: cover;
            background-position: center;
            color: #ffffff;
            padding: 55px 45px;
            min-height: 590px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .brand-badge {
            width: 70px;
            height: 70px;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.18);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            backdrop-filter: blur(10px);
        }

        .brand-title {
            font-size: 35px;
            line-height: 1.15;
            font-weight: 800;
            margin-top: 28px;
            margin-bottom: 16px;
        }

        .brand-text {
            font-size: 16px;
            line-height: 1.8;
            color: rgba(255, 255, 255, 0.88);
            max-width: 430px;
        }

        .feature-list {
            display: grid;
            gap: 14px;
            margin-top: 34px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 15px;
            color: rgba(255, 255, 255, 0.92);
        }

        .feature-item i {
            width: 34px;
            height: 34px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .login-form-panel {
            padding: 55px 48px;
        }

        .form-heading {
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 8px;
        }

        .form-subtitle {
            color: var(--muted);
            margin-bottom: 32px;
        }

        .form-label {
            font-weight: 600;
            color: #334155;
            margin-bottom: 8px;
        }

        .input-group-text {
            background: #f8fafc;
            border-color: #e2e8f0;
            color: #64748b;
        }

        .form-control {
            border-color: #e2e8f0;
            padding: 13px 14px;
            font-size: 15px;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 0.22rem rgba(15, 118, 110, 0.12);
        }

        .btn-login {
            background: var(--primary);
            border-color: var(--primary);
            border-radius: 14px;
            padding: 13px 18px;
            font-weight: 700;
            letter-spacing: 0.2px;
        }

        .btn-login:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .password-toggle {
            cursor: pointer;
            user-select: none;
        }

        .demo-box {
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            color: #115e59;
            border-radius: 16px;
            padding: 14px 16px;
            font-size: 14px;
        }

        .footer-note {
            color: #94a3b8;
            font-size: 13px;
            margin-top: 28px;
            text-align: center;
        }

        @media (max-width: 991px) {
            .brand-panel {
                min-height: auto;
                padding: 38px 30px;
            }

            .login-form-panel {
                padding: 38px 30px;
            }

            .brand-title {
                font-size: 28px;
            }
        }

        @media (max-width: 575px) {
            .login-wrapper {
                padding: 14px;
            }

            .login-card {
                border-radius: 22px;
            }

            .brand-panel {
                display: none;
            }

            .login-form-panel {
                padding: 34px 24px;
            }
        }
    </style>
</head>
<body>

<div class="login-wrapper">
    <div class="login-card">
        <div class="row g-0">
            <div class="col-lg-6">
                <div class="brand-panel">
                    <div>
                        <div class="brand-badge">
                            <i class="fa-solid fa-fish-fins"></i>
                        </div>

                        <h1 class="brand-title">
                            Fish Growth Optimization and Feed Ration System
                        </h1>

                        <p class="brand-text">
                            A web-based decision support system for managing fish batches,
                            calculating daily feed ration, monitoring growth records and producing
                            useful farm reports.
                        </p>

                        <div class="feature-list">
                            <div class="feature-item">
                                <i class="fa-solid fa-calculator"></i>
                                <span>Automated feed ration calculation</span>
                            </div>

                            <div class="feature-item">
                                <i class="fa-solid fa-database"></i>
                                <span>Centralized records for ponds, species and feeding logs</span>
                            </div>

                            <div class="feature-item">
                                <i class="fa-solid fa-chart-line"></i>
                                <span>Growth trend and FCR reporting</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <small>
                            Department of Computer Science, The Polytechnic, Ibadan
                        </small>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="login-form-panel">
                    <h2 class="form-heading">Welcome Back</h2>
                    <p class="form-subtitle">
                        Sign in to access the management dashboard.
                    </p>

                    <?php if ($flash): ?>
                        <div class="alert alert-<?= getAlertClass($flash['type']) ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($flash['message']) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= htmlspecialchars($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fa-regular fa-user"></i>
                                </span>
                                <input
                                    type="text"
                                    name="username"
                                    id="username"
                                    class="form-control"
                                    placeholder="Enter username"
                                    value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                    required
                                    autofocus
                                >
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fa-solid fa-lock"></i>
                                </span>
                                <input
                                    type="password"
                                    name="password"
                                    id="password"
                                    class="form-control"
                                    placeholder="Enter password"
                                    required
                                >
                                <span class="input-group-text password-toggle" id="togglePassword">
                                    <i class="fa-regular fa-eye"></i>
                                </span>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-login w-100">
                            <i class="fa-solid fa-right-to-bracket me-2"></i>
                            Sign In
                        </button>
                    </form>

                    <div class="demo-box mt-4">
                        <div class="fw-bold mb-1"></div>
                        <div></div>
                        <div></div>
                    </div>

                    <div class="footer-note">
                        Secure login protected with session control and CSRF token.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const togglePassword = document.getElementById('togglePassword');
    const password = document.getElementById('password');

    if (togglePassword && password) {
        togglePassword.addEventListener('click', function () {
            const icon = this.querySelector('i');

            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    }
</script>

</body>
</html>