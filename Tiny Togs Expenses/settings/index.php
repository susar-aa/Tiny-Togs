<?php
/**
 * Tiny Togs - Shop Expense Management System
 * General Application Settings Module
 */

$pageTitle = 'Application Settings';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/settings_service.php';
require_login();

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

<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h2 class="h4 fw-bold mb-1 text-dark">
            <i class="bi bi-gear-fill text-primary me-2"></i> Application Settings
        </h2>
        <p class="text-secondary small mb-0">Configure general branding, regional currency formats, date conventions, and timezone.</p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0">
        <a href="<?= e(BASE_URL) ?>/dashboard/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Return to Dashboard
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Main Settings Form -->
    <div class="col-lg-8">
        <div class="card tte-card shadow-sm border-0">
            <div class="card-header bg-white border-bottom py-3">
                <div class="d-flex align-items-center justify-content-between">
                    <h5 class="card-title fw-bold mb-0 text-dark">
                        <i class="bi bi-sliders me-2 text-primary"></i> General Configuration
                    </h5>
                    <span class="badge bg-light text-secondary border">Single-Admin System</span>
                </div>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="<?= e(BASE_URL) ?>/settings/index.php" novalidate>
                    <?= csrf_field() ?>

                    <!-- Application Name -->
                    <div class="mb-3">
                        <label for="app_name" class="form-label fw-semibold text-dark">
                            Application Name <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-app-indicator"></i></span>
                            <input type="text" class="form-control <?= isset($errors['app_name']) ? 'is-invalid' : '' ?>" 
                                   id="app_name" name="app_name" 
                                   value="<?= e($settings['app_name'] ?? 'Shop Expense Management System') ?>" 
                                   maxlength="100" required>
                            <?php if (isset($errors['app_name'])): ?>
                                <div class="invalid-feedback"><?= e($errors['app_name']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="form-text small text-muted">Displayed on reports, exports, window headers, and navigation bars.</div>
                    </div>

                    <!-- Currency Settings Row -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="currency_code" class="form-label fw-semibold text-dark">
                                Currency Code <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary"><i class="bi bi-cash-coin"></i></span>
                                <input type="text" class="form-control text-uppercase <?= isset($errors['currency_code']) ? 'is-invalid' : '' ?>" 
                                       id="currency_code" name="currency_code" 
                                       value="<?= e($settings['currency_code'] ?? 'LKR') ?>" 
                                       maxlength="10" required>
                                <?php if (isset($errors['currency_code'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['currency_code']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="form-text small text-muted">Standard 3-letter currency abbreviation (e.g. <code>LKR</code>).</div>
                        </div>

                        <div class="col-md-6">
                            <label for="currency_symbol" class="form-label fw-semibold text-dark">
                                Currency Symbol / Prefix <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary"><i class="bi bi-tag"></i></span>
                                <input type="text" class="form-control <?= isset($errors['currency_symbol']) ? 'is-invalid' : '' ?>" 
                                       id="currency_symbol" name="currency_symbol" 
                                       value="<?= e($settings['currency_symbol'] ?? 'Rs.') ?>" 
                                       maxlength="10" required>
                                <?php if (isset($errors['currency_symbol'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['currency_symbol']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="form-text small text-muted">Prefix used on financial tables and widgets (e.g. <code>Rs.</code>).</div>
                        </div>
                    </div>

                    <!-- Date Format & Timezone Row -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="date_format" class="form-label fw-semibold text-dark">
                                Date Display Format <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary"><i class="bi bi-calendar-event"></i></span>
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
                            </div>
                            <div class="form-text small text-muted">Date layout format across tables and PDF headers.</div>
                        </div>

                        <div class="col-md-6">
                            <label for="timezone" class="form-label fw-semibold text-dark">
                                System Timezone <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary"><i class="bi bi-globe2"></i></span>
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
                            </div>
                            <div class="form-text small text-muted">Standard timezone for date calculation and timestamps.</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                        <span class="text-muted small">
                            <i class="bi bi-info-circle me-1"></i> Changes will be recorded in the audit trail.
                        </span>
                        <button type="submit" class="btn btn-primary px-4 fw-medium">
                            <i class="bi bi-check-lg me-1"></i> Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Live Preview & Diagnostic Sidebar -->
    <div class="col-lg-4">
        <!-- Live Format Preview Card -->
        <div class="card tte-card shadow-sm border-0 mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="card-title fw-bold mb-0 text-dark">
                    <i class="bi bi-eye text-primary me-2"></i> Live Format Preview
                </h6>
            </div>
            <div class="card-body p-3">
                <div class="mb-3">
                    <div class="text-muted small">Current Date Render:</div>
                    <div class="fw-bold fs-6 text-dark mt-1">
                        <i class="bi bi-calendar3 text-muted me-1"></i>
                        <?= e(format_date(date('Y-m-d'))) ?>
                    </div>
                </div>
                <div class="mb-3">
                    <div class="text-muted small">Currency Display Render:</div>
                    <div class="fw-bold fs-6 text-success mt-1">
                        <i class="bi bi-tag-fill me-1"></i>
                        <?= e(format_currency(25480.50, 2, true)) ?>
                        <span class="text-secondary small fw-normal">(<?= e($settings['currency_code']) ?>)</span>
                    </div>
                </div>
                <div>
                    <div class="text-muted small">Local Timezone Clock:</div>
                    <div class="fw-bold fs-6 text-dark mt-1">
                        <i class="bi bi-clock-history text-muted me-1"></i>
                        <?= date('Y-m-d H:i:s') ?>
                        <span class="badge bg-secondary-subtle text-secondary small ms-1"><?= e($settings['timezone']) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- System & Environment Diagnostics -->
        <div class="card tte-card shadow-sm border-0">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="card-title fw-bold mb-0 text-dark">
                    <i class="bi bi-cpu text-primary me-2"></i> Environment Diagnostics
                </h6>
            </div>
            <div class="card-body p-3 small">
                <ul class="list-unstyled mb-0">
                    <li class="py-1 d-flex justify-content-between">
                        <span class="text-muted">PHP Engine:</span>
                        <span class="fw-medium font-monospace"><?= e($phpVersion) ?></span>
                    </li>
                    <li class="py-1 d-flex justify-content-between border-top">
                        <span class="text-muted">Database Server:</span>
                        <span class="fw-medium font-monospace text-truncate" style="max-width: 170px;" title="<?= e($dbInfo) ?>"><?= e($dbInfo) ?></span>
                    </li>
                    <li class="py-1 d-flex justify-content-between border-top">
                        <span class="text-muted">Database Name:</span>
                        <span class="fw-medium font-monospace"><?= e(DB_NAME) ?></span>
                    </li>
                    <li class="py-1 d-flex justify-content-between border-top">
                        <span class="text-muted">App Environment:</span>
                        <span class="badge bg-success-subtle text-success">Local XAMPP</span>
                    </li>
                    <li class="py-1 d-flex justify-content-between border-top">
                        <span class="text-muted">Audit Protection:</span>
                        <span class="badge bg-primary-subtle text-primary">Immutable Logs</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
