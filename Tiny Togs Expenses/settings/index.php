<?php
/**
 * Tiny Togs - Shop Expense Management System
 * General Application Settings Module
 */

$pageTitle = 'Application Settings';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_login();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/settings_service.php';

$errors = [];
$settings = get_all_settings();

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Security validation failed (Invalid CSRF token). Please try again.');
        redirect('settings/index.php');
    }

    $updateData = [
        'app_name'        => $_POST['app_name'] ?? '',
        'currency_code'   => $_POST['currency_code'] ?? '',
        'currency_symbol' => $_POST['currency_symbol'] ?? '',
        'date_format'     => $_POST['date_format'] ?? '',
        'timezone'        => $_POST['timezone'] ?? ''
    ];

    $currentUser = current_user();
    $result = update_app_settings($updateData, $currentUser['id'] ?? null);

    if ($result['success']) {
        set_flash('success', $result['message']);
        redirect('settings/index.php');
    } else {
        $errors = $result['errors'];
        set_flash('danger', $result['message']);
        // Keep user inputs in form
        $settings = array_merge($settings, $updateData);
    }
}

$dateFormats = get_supported_date_formats();
$timezones = get_supported_timezones();

// Server Diagnostics
$phpVersion = PHP_VERSION;
$serverSoftware = $_SERVER['SERVER_SOFTWARE'] ?? 'Apache / XAMPP';
$dbInfo = 'MySQL / MariaDB';
try {
    $dbVer = getDb()->query("SELECT VERSION()")->fetchColumn();
    if ($dbVer) {
        $dbInfo .= ' ' . $dbVer;
    }
} catch (Exception $e) {
    // Silently continue
}
?>

<!-- Top Bar -->
<div class="tte-ws-topbar mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="tte-ws-pill-chip fw-bold">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 24px; height: 24px; background: rgba(99,102,241,0.12); color: #6366f1;">
                <i class="bi bi-gear" style="font-size: 0.8rem;"></i>
            </span>
            <span>Application Settings</span>
        </div>

        <span class="tte-ws-pill-chip text-muted">
            <i class="bi bi-shield-lock text-success"></i>
            <span>Single-Admin System</span>
        </span>
    </div>

    <div class="d-flex align-items-center gap-2">
        <a href="<?= e(BASE_URL) ?>/dashboard/index.php" class="tte-ws-btn-pill">
            <i class="bi bi-arrow-left"></i>
            <span>Dashboard</span>
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Main Settings Form -->
    <div class="col-lg-8">
        <div class="tte-card">
            <div class="tte-card-header d-flex align-items-center justify-content-between">
                <span style="font-size: 0.92rem;">General Configuration</span>
                <span class="text-muted small fw-normal">Regional &amp; display preferences</span>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= e(BASE_URL) ?>/settings/index.php" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3 g-md-4">
                        <!-- Application Name -->
                        <div class="col-12">
                            <label for="app_name" class="form-label">
                                Application Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control <?= isset($errors['app_name']) ? 'is-invalid' : '' ?>"
                                   id="app_name" name="app_name"
                                   value="<?= e($settings['app_name'] ?? 'Shop Expense Management System') ?>"
                                   maxlength="100" required>
                            <?php if (isset($errors['app_name'])): ?>
                                <div class="invalid-feedback"><?= e($errors['app_name']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">Displayed on reports, exports, window headers, and navigation.</div>
                        </div>

                        <!-- Currency Code -->
                        <div class="col-md-6">
                            <label for="currency_code" class="form-label">
                                Currency Code <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control text-uppercase <?= isset($errors['currency_code']) ? 'is-invalid' : '' ?>"
                                   id="currency_code" name="currency_code"
                                   value="<?= e($settings['currency_code'] ?? 'LKR') ?>"
                                   maxlength="10" required>
                            <?php if (isset($errors['currency_code'])): ?>
                                <div class="invalid-feedback"><?= e($errors['currency_code']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">3-letter code (e.g. <code>LKR</code>).</div>
                        </div>

                        <!-- Currency Symbol -->
                        <div class="col-md-6">
                            <label for="currency_symbol" class="form-label">
                                Currency Symbol / Prefix <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control <?= isset($errors['currency_symbol']) ? 'is-invalid' : '' ?>"
                                   id="currency_symbol" name="currency_symbol"
                                   value="<?= e($settings['currency_symbol'] ?? 'Rs.') ?>"
                                   maxlength="10" required>
                            <?php if (isset($errors['currency_symbol'])): ?>
                                <div class="invalid-feedback"><?= e($errors['currency_symbol']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">Prefix on tables &amp; cards (e.g. <code>Rs.</code>).</div>
                        </div>

                        <!-- Date Display Format -->
                        <div class="col-md-6">
                            <label for="date_format" class="form-label">
                                Date Display Format <span class="text-danger">*</span>
                            </label>
                            <select class="form-select <?= isset($errors['date_format']) ? 'is-invalid' : '' ?>"
                                    id="date_format" name="date_format" required>
                                <?php foreach ($dateFormats as $fmtKey => $fmtLabel): ?>
                                    <option value="<?= e($fmtKey) ?>" <?= ($settings['date_format'] === $fmtKey) ? 'selected' : '' ?>>
                                        <?= e($fmtLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['date_format'])): ?>
                                <div class="invalid-feedback"><?= e($errors['date_format']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">Used across tables and PDF headers.</div>
                        </div>

                        <!-- System Timezone -->
                        <div class="col-md-6">
                            <label for="timezone" class="form-label">
                                System Timezone <span class="text-danger">*</span>
                            </label>
                            <select class="form-select <?= isset($errors['timezone']) ? 'is-invalid' : '' ?>"
                                    id="timezone" name="timezone" required>
                                <?php foreach ($timezones as $tzKey => $tzLabel): ?>
                                    <option value="<?= e($tzKey) ?>" <?= ($settings['timezone'] === $tzKey) ? 'selected' : '' ?>>
                                        <?= e($tzLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['timezone'])): ?>
                                <div class="invalid-feedback"><?= e($errors['timezone']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">Timezone for date calculations and logs.</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between pt-3 mt-4 border-top" style="border-color: #f2f3f8 !important;">
                        <span class="text-muted small">
                            <i class="bi bi-shield-check text-primary me-1"></i>Changes are recorded in the audit trail.
                        </span>
                        <button type="submit" class="tte-ws-btn-pill dark px-4">
                            <i class="bi bi-check-lg"></i>
                            <span>Save Settings</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Live Preview & Diagnostic Sidebar -->
    <div class="col-lg-4 d-flex flex-column gap-3">
        <!-- Live Format Preview Card -->
        <div class="tte-card">
            <div class="tte-card-header">
                <span style="font-size: 0.92rem;">Live Format Preview</span>
            </div>
            <div class="card-body">
                <div class="tte-pc-breakdown small">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted">Date Render</span>
                        <span class="fw-semibold text-dark"><?= e(format_date(date('Y-m-d'))) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Currency Render</span>
                        <span class="fw-bold text-success tabular-nums">
                            <?= e(format_currency(25480.50, 2, true)) ?>
                            <span class="text-muted fw-normal">(<?= e($settings['currency_code']) ?>)</span>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Local Clock</span>
                        <span class="fw-semibold text-dark tabular-nums"><?= date('Y-m-d H:i') ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Timezone</span>
                        <span class="badge bg-light text-secondary border"><?= e($settings['timezone']) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- System & Environment Diagnostics -->
        <div class="tte-card">
            <div class="tte-card-header">
                <span style="font-size: 0.92rem;">Environment Diagnostics</span>
            </div>
            <div class="card-body">
                <div class="tte-pc-breakdown small">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted">PHP Engine</span>
                        <span class="fw-medium font-monospace text-dark"><?= e($phpVersion) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Database Server</span>
                        <span class="fw-medium font-monospace text-dark text-truncate" style="max-width: 170px;" title="<?= e($dbInfo) ?>"><?= e($dbInfo) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Database Name</span>
                        <span class="fw-medium font-monospace text-dark"><?= e(DB_NAME) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                        <span class="text-muted">Audit Protection</span>
                        <span class="badge bg-primary-subtle text-primary">Immutable Logs</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
