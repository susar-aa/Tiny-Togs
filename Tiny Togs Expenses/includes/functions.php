<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Helper and Utility Functions
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/settings_service.php';

/**
 * Escape HTML output for XSS prevention
 *
 * @param mixed $value
 * @return string
 */
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitize text input string
 *
 * @param string|null $input
 * @return string
 */
function clean_input(?string $input): string {
    if ($input === null) {
        return '';
    }
    return trim(strip_tags($input));
}

/**
 * Redirect to an application URL
 *
 * @param string $path E.g., '/auth/login.php' or '/dashboard/'
 * @return void
 */
function redirect(string $path): void {
    $url = (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0)
        ? $path
        : BASE_URL . '/' . ltrim($path, '/');

    if (!headers_sent()) {
        header("Location: " . $url);
    } else {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        echo "<script>window.location.href='{$safeUrl}';</script>";
        echo "<noscript><meta http-equiv=\"refresh\" content=\"0;url={$safeUrl}\"></noscript>";
    }
    exit;
}

/**
 * Set a flash message for display on next request
 *
 * @param string $type 'success', 'danger', 'warning', 'info'
 * @param string $message
 * @return void
 */
function set_flash(string $type, string $message): void {
    if (!isset($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][$type][] = $message;
}

/**
 * Get and clear flash messages of a specific type or all
 *
 * @param string|null $type
 * @return array
 */
function get_flashes(?string $type = null): array {
    if (!isset($_SESSION['flash_messages'])) {
        return [];
    }

    if ($type !== null) {
        $messages = $_SESSION['flash_messages'][$type] ?? [];
        unset($_SESSION['flash_messages'][$type]);
        return $messages;
    }

    $all = $_SESSION['flash_messages'];
    $_SESSION['flash_messages'] = [];
    return $all;
}

/**
 * Render flash messages as Bootstrap alerts
 *
 * @return string
 */
function render_flashes(): string {
    $flashes = get_flashes();
    if (empty($flashes)) {
        return '';
    }

    $html = '';
    foreach ($flashes as $type => $messages) {
        $alertClass = 'alert-' . ($type === 'error' ? 'danger' : $type);
        $iconClass = match($type) {
            'success' => 'bi-check-circle-fill',
            'warning' => 'bi-exclamation-triangle-fill',
            'danger', 'error' => 'bi-x-octagon-fill',
            default => 'bi-info-circle-fill'
        };

        foreach ($messages as $msg) {
            $html .= '<div class="alert ' . e($alertClass) . ' alert-dismissible fade show d-flex align-items-center" role="alert">';
            $html .= '<i class="bi ' . e($iconClass) . ' me-2 flex-shrink-0 fs-5"></i>';
            $html .= '<div>' . e($msg) . '</div>';
            $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
            $html .= '</div>';
        }
    }
    return $html;
}

/**
 * Get Client IP address accurately
 *
 * @return string
 */
function get_client_ip(): string {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ipList = explode(',', $_SERVER[$key]);
            $ip = trim($ipList[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '127.0.0.1';
}

/**
 * Format monetary amount (LKR / standard currency display)
 *
 * @param float|string $amount
 * @param int $decimals
 * @param bool $withSymbol
 * @return string
 */
function format_currency($amount, int $decimals = 2, bool $withSymbol = false): string {
    $num = number_format((float)$amount, $decimals, '.', ',');
    if ($withSymbol) {
        $symbol = function_exists('get_setting') ? get_setting('currency_symbol', 'Rs.') : 'Rs.';
        return $symbol . ' ' . $num;
    }
    return $num;
}

/**
 * Format date nicely with application settings format fallback
 *
 * @param string|null $date
 * @param string|null $format
 * @return string
 */
function format_date(?string $date, ?string $format = null): string {
    if (empty($date)) {
        return '-';
    }
    if ($format === null) {
        $format = function_exists('get_setting') ? get_setting('date_format', 'd M Y') : 'd M Y';
    }
    return date($format, strtotime($date));
}
