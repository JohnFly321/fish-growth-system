<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'User Management';
$errors = [];
$csrf = generateCSRFToken();

if (!isAdmin()) {
    setFlash('error', 'Access denied. Only administrators can manage users.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function userStatusBadge($status) {
    return ((int)$status === 1) ? 'bg-success' : 'bg-danger';
}

function userStatusText($status) {
    return ((int)$status === 1) ? 'Active' : 'Inactive';
}

function userRoleBadge($role) {
    return $role === 'admin' ? 'bg-primary' : 'bg-secondary';
}

/* ------------------------------------------------------------
 * HANDLE FORM ACTIONS
 * ---------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/pages/users.php');
    }

    $action = $_POST['action'] ?? '';

    /* ---------- ADD OR UPDATE USER ---------- */
    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $username = sanitize($_POST['username'] ?? '');
        $fullName = sanitize($_POST['full_name'] ?? '');
        $email    = sanitize($_POST['email'] ?? '');
        $role     = sanitize($_POST['role'] ?? 'attendant');
        $password = $_POST['password'] ?? '';
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $allowedRoles = ['admin', 'attendant'];

        if ($username === '') {
            $errors[] = 'Username is required.';
        }

        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        }

        if (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'Invalid user role selected.';
        }

        if ($id === 0 && trim($password) === '') {
            $errors[] = 'Password is required for a new user.';
        }

        if (trim($password) !== '' && strlen($password) < 6) {
            $errors[] = 'Password must be at least 6 characters.';
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if ($id === getCurrentUserId() && $isActive === 0) {
            $errors[] = 'You cannot deactivate your own account.';
        }

        if ($id === getCurrentUserId() && $role !== 'admin') {
            $errors[] = 'You cannot remove your own administrator role.';
        }

        /* Check duplicate username */
        if ($username !== '' && empty($errors)) {
            try {
                $checkSql = "SELECT COUNT(*) FROM users WHERE username = :username";
                $checkParams = [':username' => $username];

                if ($id > 0) {
                    $checkSql .= " AND id != :id";
                    $checkParams[':id'] = $id;
                }

                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute($checkParams);

                if ($checkStmt->fetchColumn() > 0) {
                    $errors[] = 'This username is already taken.';
                }
            } catch (PDOException $e) {
                $errors[] = 'Unable to validate username at the moment.';
            }
        }

        if (empty($errors)) {
            try {
                if ($id > 0) {
                    if (trim($password) !== '') {
                        $hash = password_hash($password, PASSWORD_DEFAULT);

                        $stmt = $pdo->prepare("
                            UPDATE users SET
                                username = :username,
                                full_name = :full_name,
                                email = :email,
                                role = :role,
                                password = :password,
                                is_active = :is_active
                            WHERE id = :id
                        ");

                        $stmt->execute([
                            ':username'  => $username,
                            ':full_name' => $fullName,
                            ':email'     => $email ?: null,
                            ':role'      => $role,
                            ':password'  => $hash,
                            ':is_active' => $isActive,
                            ':id'        => $id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users SET
                                username = :username,
                                full_name = :full_name,
                                email = :email,
                                role = :role,
                                is_active = :is_active
                            WHERE id = :id
                        ");

                        $stmt->execute([
                            ':username'  => $username,
                            ':full_name' => $fullName,
                            ':email'     => $email ?: null,
                            ':role'      => $role,
                            ':is_active' => $isActive,
                            ':id'        => $id
                        ]);
                    }

                    if ($id === getCurrentUserId()) {
                        $_SESSION['username'] = $username;
                        $_SESSION['full_name'] = $fullName;
                        $_SESSION['role'] = $role;
                    }

                    setFlash('success', 'User updated successfully.');
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare("
                        INSERT INTO users (
                            username, password, full_name, email, role, is_active
                        ) VALUES (
                            :username, :password, :full_name, :email, :role, :is_active
                        )
                    ");

                    $stmt->execute([
                        ':username'  => $username,
                        ':password'  => $hash,
                        ':full_name' => $fullName,
                        ':email'     => $email ?: null,
                        ':role'      => $role,
                        ':is_active' => $isActive
                    ]);

                    setFlash('success', 'New user added successfully.');
                }

                redirect(BASE_URL . '/pages/users.php');
            } catch (PDOException $e) {
                setFlash('error', 'Database error while saving user.');
                redirect(BASE_URL . '/pages/users.php');
            }
        }
    }

    /* ---------- ACTIVATE OR DEACTIVATE USER ---------- */
    if ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id === getCurrentUserId()) {
            setFlash('error', 'You cannot deactivate your own account.');
            redirect(BASE_URL . '/pages/users.php');
        }

        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
                    WHERE id = :id
                ");
                $stmt->execute([':id' => $id]);

                setFlash('success', 'User status updated successfully.');
            } catch (PDOException $e) {
                setFlash('error', 'Unable to update user status.');
            }
        }

        redirect(BASE_URL . '/pages/users.php');
    }

    /* ---------- DELETE USER ---------- */
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id === getCurrentUserId()) {
            setFlash('error', 'You cannot delete your own account.');
            redirect(BASE_URL . '/pages/users.php');
        }

        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $stmt->execute([':id' => $id]);

                setFlash('success', 'User deleted successfully.');
            } catch (PDOException $e) {
                setFlash('error', 'Unable to delete this user because it may be linked to system records.');
            }
        }

        redirect(BASE_URL . '/pages/users.php');
    }
}

/* ------------------------------------------------------------
 * FETCH USERS
 * ---------------------------------------------------------- */
try {
    $stmt = $pdo->query("
        SELECT id, username, full_name, email, role, is_active, last_login, created_at
        FROM users
        ORDER BY created_at DESC
    ");
    $users = $stmt->fetchAll();

    $totalUsers = count($users);
    $activeUsers = 0;
    $adminUsers = 0;

    foreach ($users as $u) {
        if ((int)$u['is_active'] === 1) {
            $activeUsers++;
        }

        if ($u['role'] === 'admin') {
            $adminUsers++;
        }
    }
} catch (PDOException $e) {
    $users = [];
    $totalUsers = 0;
    $activeUsers = 0;
    $adminUsers = 0;
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h2>User Management</h2>
        <p>Create user accounts, assign roles and control access to the system.</p>
    </div>

    <button type="button" class="btn btn-primary" id="addUserBtn">
        <i class="fa-solid fa-user-plus me-2"></i>Add User
    </button>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <strong>Please fix the following:</strong>
    <ul class="mb-0 mt-1">
        <?php foreach ($errors as $error): ?>
            <li><?= h($error) ?></li>
        <?php endforeach; ?>
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon teal">
                    <i class="fa-solid fa-users"></i>
                </div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= number_format($totalUsers) ?></div>
                    <div class="stat-label">Total Users</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon blue">
                    <i class="fa-solid fa-user-check"></i>
                </div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= number_format($activeUsers) ?></div>
                    <div class="stat-label">Active Users</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon violet">
                    <i class="fa-solid fa-user-shield"></i>
                </div>
                <div>
                    <div class="stat-value" style="font-size:24px;"><?= number_format($adminUsers) ?></div>
                    <div class="stat-label">Administrators</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card table-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last Login</th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($users)): ?>
                <tr>
                    <td colspan="7" class="text-center py-5 text-muted">
                        <i class="fa-solid fa-users fa-2x mb-3 d-block" style="opacity:0.3;"></i>
                        No users found.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <span class="user-avatar" style="width:38px;height:38px;font-size:14px;">
                                    <?= strtoupper(substr($u['full_name'], 0, 1)) ?>
                                </span>
                                <div>
                                    <div class="fw-semibold">
                                        <?= h($u['full_name']) ?>
                                        <?php if ((int)$u['id'] === getCurrentUserId()): ?>
                                            <span class="badge bg-light text-dark ms-1">You</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted">@<?= h($u['username']) ?></small>
                                </div>
                            </div>
                        </td>

                        <td><?= h($u['email'] ?: '—') ?></td>

                        <td>
                            <span class="badge <?= userRoleBadge($u['role']) ?>">
                                <?= h(ucfirst($u['role'])) ?>
                            </span>
                        </td>

                        <td>
                            <span class="badge <?= userStatusBadge($u['is_active']) ?>">
                                <?= userStatusText($u['is_active']) ?>
                            </span>
                        </td>

                        <td>
                            <?= $u['last_login'] ? formatDateTime($u['last_login']) : '<span class="text-muted">Never</span>' ?>
                        </td>

                        <td><?= formatDate($u['created_at']) ?></td>

                        <td class="text-end">
                            <button type="button"
                                class="btn btn-sm btn-outline-primary edit-btn"
                                data-id="<?= h($u['id']) ?>"
                                data-username="<?= h($u['username']) ?>"
                                data-full-name="<?= h($u['full_name']) ?>"
                                data-email="<?= h($u['email'] ?? '') ?>"
                                data-role="<?= h($u['role']) ?>"
                                data-active="<?= h($u['is_active']) ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>

                            <?php if ((int)$u['id'] !== getCurrentUserId()): ?>
                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= h($u['id']) ?>">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <button type="submit"
                                    class="btn btn-sm <?= (int)$u['is_active'] === 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                    data-bs-toggle="tooltip"
                                    title="<?= (int)$u['is_active'] === 1 ? 'Deactivate user' : 'Activate user' ?>">
                                    <i class="fa-solid <?= (int)$u['is_active'] === 1 ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                </button>
                            </form>

                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= h($u['id']) ?>">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger confirm-delete">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ADD / EDIT USER MODAL -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:20px;border:0;">
            <form method="POST" action="">
                <div class="modal-header" style="border-bottom:1px solid #e2e8f0;">
                    <h5 class="modal-title fw-bold" id="userModalTitle">Add User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" id="user_id" value="">

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" id="full_name" class="form-control" placeholder="e.g. Farm Manager" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" id="username" class="form-control" placeholder="e.g. manager" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" id="email" class="form-control" placeholder="e.g. user@example.com">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Role <span class="text-danger">*</span></label>
                            <select name="role" id="role" class="form-select" required>
                                <option value="admin">Administrator</option>
                                <option value="attendant">Farm Attendant</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" id="passwordLabel">
                                Password <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="password" name="password" id="password" class="form-control" placeholder="Minimum 6 characters">
                                <button type="button" class="btn btn-outline-secondary" id="togglePassword">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted" id="passwordHelp">
                                Required when creating a new user.
                            </small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label d-block">Account Status</label>

                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" checked>
                                <label class="form-check-label" for="is_active">
                                    Active account
                                </label>
                            </div>

                            <small class="text-muted">
                                Inactive users cannot log into the system.
                            </small>
                        </div>
                    </div>

                    <div class="alert mb-0" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;">
                        <i class="fa-solid fa-circle-info me-2"></i>
                        Administrators can manage all records and users. Farm attendants can enter operational data but cannot manage users.
                    </div>
                </div>

                <div class="modal-footer" style="border-top:1px solid #e2e8f0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>

                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-2"></i>
                        <span id="userSubmitText">Save User</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = new bootstrap.Modal(document.getElementById('userModal'));

    var addBtn = document.getElementById('addUserBtn');
    var userId = document.getElementById('user_id');
    var fullName = document.getElementById('full_name');
    var username = document.getElementById('username');
    var email = document.getElementById('email');
    var role = document.getElementById('role');
    var password = document.getElementById('password');
    var isActive = document.getElementById('is_active');
    var title = document.getElementById('userModalTitle');
    var submitText = document.getElementById('userSubmitText');
    var passwordLabel = document.getElementById('passwordLabel');
    var passwordHelp = document.getElementById('passwordHelp');

    addBtn.addEventListener('click', function () {
        title.textContent = 'Add User';
        submitText.textContent = 'Save User';

        userId.value = '';
        fullName.value = '';
        username.value = '';
        email.value = '';
        role.value = 'attendant';
        password.value = '';
        isActive.checked = true;

        password.required = true;
        passwordLabel.innerHTML = 'Password <span class="text-danger">*</span>';
        passwordHelp.textContent = 'Required when creating a new user.';

        modal.show();
    });

    document.querySelectorAll('.edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            title.textContent = 'Edit User';
            submitText.textContent = 'Update User';

            userId.value = btn.dataset.id;
            fullName.value = btn.dataset.fullName;
            username.value = btn.dataset.username;
            email.value = btn.dataset.email;
            role.value = btn.dataset.role;
            password.value = '';
            isActive.checked = btn.dataset.active === '1';

            password.required = false;
            passwordLabel.innerHTML = 'New Password';
            passwordHelp.textContent = 'Leave blank if you do not want to change the password.';

            modal.show();
        });
    });

    var togglePassword = document.getElementById('togglePassword');

    togglePassword.addEventListener('click', function () {
        var icon = this.querySelector('i');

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
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>