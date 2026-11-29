<?php
declare(strict_types=1);

/**
 * GET /admin/dashboard_fragment.php
 * Live-refresh endpoint for admin/dashboard.php.
 *
 *   (no query)   -> fresh HTML for every live panel + audit chart data
 *   ?probe=1     -> {"mark": "<audit id>:<backup time>"} only
 *
 * Same access rule as the dashboard itself. Read-only: it never writes, so
 * it can never trigger a realtime event (no refresh loops).
 */

require_once __DIR__ . '/../authentication/guard.php';
require_access('user_management', 'view', 'all', ['admin']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../classes/Rbac.php';
require_once __DIR__ . '/_dashboard_data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit(json_encode(['ok' => false, 'error' => 'Method not allowed']));
}

// Release the session lock: this endpoint only reads, and the page may poll
// while the user opens other tabs. $_SESSION stays readable after this.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;

try {
    if (isset($_GET['probe'])) {
        exit(json_encode(['ok' => true, 'mark' => adash_audit_mark($pdo)], $jsonFlags));
    }

    $dash = adash_collect($pdo, false);

    $panels = [];
    foreach (adash_live_panels() as $name) {
        $panels[$name] = adash_render($name, $dash);
    }

    echo json_encode([
        'ok'      => true,
        'updated' => date('M j, Y · g:i A'),
        'mark'    => (string)$dash['auditMark'],
        'panels'  => $panels,
        'audit'   => [
            'labels' => $dash['auditLabels'],
            'totals' => $dash['auditTotals'],
            'failed' => $dash['auditFailed'],
        ],
    ], $jsonFlags);
} catch (Throwable $e) {
    error_log('Admin dashboard fragment failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not refresh the dashboard']);
}
