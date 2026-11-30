<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Application Settings Service
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/audit_service.php';

// In-memory cache for request lifecycle
$_app_settings_cache = null;

/**
 * Get all application settings as key-value pairs
 *
 * @param bool $fresh
 * @return array
 */
function get_all_settings(bool $fresh = false): array {
    global $_app_settings_cache;

    if ($_app_settings_cache !== null && !$fresh) {
        return $_app_settings_cache;
    }

    $defaultSettings = [
        'app_name'        => 'Shop Expense Management System',
        'currency_code'   => 'LKR',
        'currency_symbol' => 'Rs.',
        'date_format'     => 'd M Y',
        'timezone'        => 'Asia/Colombo'
    ];

    try {
        $db = getDb();
        $stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
        $dbSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $_app_settings_cache = array_merge($defaultSettings, $dbSettings ?: []);
    } catch (Exception $e) {
        // Fallback to defaults on DB error
        $_app_settings_cache = $defaultSettings;
    }

    return $_app_settings_cache;
}

/**
 * Get a specific setting value
 *
 * @param string $key
 * @param mixed $default
 * @return string
 */
function get_setting(string $key, $default = null): string {
    $settings = get_all_settings();
    return $settings[$key] ?? (string)$default;
}

/**
 * Supported date formats for the application
 *
 * @return array
 */
function get_supported_date_formats(): array {
    return [
        'd M Y'  => '01 Dec 2026 (d M Y)',
        'Y-m-d'  => '2026-12-01 (Y-m-d)',
        'd/m/Y'  => '01/12/2026 (d/m/Y)',
        'm/d/Y'  => '12/01/2026 (m/d/Y)',
        'M d, Y' => 'Dec 01, 2026 (M d, Y)'
    ];
}

/**
 * Supported timezones (curated, focused on Sri Lanka & regional)
 *
 * @return array
 */
function get_supported_timezones(): array {
    return [
        'Asia/Colombo'   => 'Asia/Colombo (GMT+5:30 - Sri Lanka Standard Time)',
        'Asia/Kolkata'   => 'Asia/Kolkata (GMT+5:30)',
        'UTC'            => 'UTC (Coordinated Universal Time)',
        'Asia/Singapore' => 'Asia/Singapore (GMT+8:00)',
        'Asia/Dubai'     => 'Asia/Dubai (GMT+4:00)'
    ];
}

/**
 * Update application settings
 *
 * @param array $input
 * @param int|null $userId
 * @return array ['success' => bool, 'message' => string, 'errors' => array]
 */
function update_app_settings(array $input, ?int $userId = null): array {
    $errors = [];
    $appName = trim($input['app_name'] ?? '');
    $currencyCode = strtoupper(trim($input['currency_code'] ?? ''));
    $currencySymbol = trim($input['currency_symbol'] ?? '');
    $dateFormat = trim($input['date_format'] ?? '');
    $timezone = trim($input['timezone'] ?? '');

    // 1. Validation
    if (empty($appName)) {
        $errors['app_name'] = 'Application name cannot be empty.';
    } elseif (mb_strlen($appName) > 100) {
        $errors['app_name'] = 'Application name cannot exceed 100 characters.';
    }

    if (empty($currencyCode)) {
        $errors['currency_code'] = 'Currency code is required (e.g., LKR).';
    } elseif (strlen($currencyCode) > 10) {
        $errors['currency_code'] = 'Currency code cannot exceed 10 characters.';
    }

    if (empty($currencySymbol)) {
        $errors['currency_symbol'] = 'Currency symbol is required (e.g., Rs.).';
    } elseif (mb_strlen($currencySymbol) > 10) {
        $errors['currency_symbol'] = 'Currency symbol cannot exceed 10 characters.';
    }

    $validDateFormats = get_supported_date_formats();
    if (!array_key_exists($dateFormat, $validDateFormats)) {
        $errors['date_format'] = 'Selected date display format is invalid.';
    }

    $validTimezones = get_supported_timezones();
    if (!array_key_exists($timezone, $validTimezones) && !in_array($timezone, timezone_identifiers_list())) {
        $errors['timezone'] = 'Selected timezone is invalid.';
    }

    if (!empty($errors)) {
        return [
            'success' => false,
            'message' => 'Please correct the validation errors below.',
            'errors'  => $errors
        ];
    }

    $db = getDb();
    $currentSettings = get_all_settings(true);

    $newSettings = [
        'app_name'        => $appName,
        'currency_code'   => $currencyCode,
        'currency_symbol' => $currencySymbol,
        'date_format'     => $dateFormat,
        'timezone'        => $timezone
    ];

    // Determine changed fields
    $changed = [];
    $oldValues = [];
    $newValues = [];
    foreach ($newSettings as $k => $v) {
        if (($currentSettings[$k] ?? '') !== $v) {
            $changed[] = $k;
            $oldValues[$k] = $currentSettings[$k] ?? '';
            $newValues[$k] = $v;
        }
    }

    if (empty($changed)) {
        return [
            'success' => true,
            'message' => 'No settings were changed.',
            'errors'  => []
        ];
    }

    try {
        $db->beginTransaction();

        $stmt = $db->prepare("
            INSERT INTO app_settings (setting_key, setting_value) 
            VALUES (:key, :val) 
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");

        foreach ($newSettings as $k => $v) {
            $stmt->execute([
                ':key' => $k,
                ':val' => $v
            ]);
        }

        // Audit logging
        $summary = "Updated application settings (" . implode(', ', $changed) . ")";
        log_audit_action(
            'UPDATE_SETTINGS',
            'app_settings',
            1,
            $oldValues,
            $newValues,
            null,
            $summary,
            $changed
        );

        $db->commit();

        // Refresh in-memory cache
        get_all_settings(true);

        return [
            'success' => true,
            'message' => 'Application settings updated successfully.',
            'errors'  => []
        ];
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("Settings update error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to save settings due to a database error.',
            'errors'  => ['general' => $e->getMessage()]
        ];
    }
}
