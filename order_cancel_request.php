<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$root = __DIR__;

$guardCandidates = [
    $root . '/includes/auth.php',
    $root . '/includes/auth_bootstrap.php',
    $root . '/includes/head.php',
];

foreach ($guardCandidates as $guardFile) {
    if (is_file($guardFile)) {
        require_once $guardFile;
        break;
    }
}

require_once $root . '/includes/order_cancel.php';

$refundHelperFile = $root . '/includes/order_refund.php';
if (is_file($refundHelperFile)) {
    require_once $refundHelperFile;
}

if (!function_exists('bvocr_h')) {
    function bvocr_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('bvocr_now')) {
    function bvocr_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('bvocr_redirect')) {
    function bvocr_redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('bvocr_build_url')) {
    function bvocr_build_url(string $path, array $params = []): string
    {
        $path = trim($path);
        if ($path === '') {
            $path = '/';
        }

        $clean = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $clean[$key] = $value;
        }

        if (!$clean) {
            return $path;
        }

        return $path . (strpos($path, '?') === false ? '?' : '&') . http_build_query($clean);
    }
}

if (!function_exists('bvocr_is_safe_return_url')) {
    function bvocr_is_safe_return_url(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        if (preg_match('~^https?://~i', $url)) {
            return false;
        }

        if (stripos($url, 'javascript:') === 0) {
            return false;
        }

        if (strpos($url, "\r") !== false || strpos($url, "\n") !== false) {
            return false;
        }

        return true;
    }
}

if (!function_exists('bvocr_order_view_url')) {
    function bvocr_order_view_url(int $orderId): string
    {
        $candidates = [
            '/member/order_view.php',
            '/member/orders_view.php',
            '/member/order-detail.php',
            '/member/order_detail.php',
            '/order_detail.php',
            '/orders.php',
            '/member/orders.php',
        ];

        foreach ($candidates as $candidate) {
            $full = __DIR__ . $candidate;
            if (is_file($full)) {
                if (strpos(basename($candidate), 'orders.php') !== false) {
                    return bvocr_build_url($candidate, ['order_id' => $orderId]);
                }
                return bvocr_build_url($candidate, ['id' => $orderId]);
            }
        }

        return bvocr_build_url('/member/orders.php', ['order_id' => $orderId]);
    }
}

if (!function_exists('bvocr_get_return_url')) {
    function bvocr_get_return_url(int $orderId): string
    {
        $candidate = trim((string) ($_POST['return_url'] ?? $_GET['return_url'] ?? ''));
        if (bvocr_is_safe_return_url($candidate)) {
            return $candidate;
        }

        return bvocr_order_view_url($orderId);
    }
}

if (!function_exists('bvocr_request_kind')) {
    function bvocr_request_kind(): string
    {
        $candidates = [
            $_POST['request_kind'] ?? null,
            $_POST['request_type'] ?? null,
            $_POST['intent'] ?? null,
            $_GET['request_kind'] ?? null,
            $_GET['request_type'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $value = strtolower(trim((string) $candidate));
            if (in_array($value, ['cancel', 'refund'], true)) {
                return $value;
            }
        }

        return 'cancel';
    }
}

if (!function_exists('bvocr_flash_key')) {
    function bvocr_flash_key(string $requestKind): string
    {
        return $requestKind === 'refund' ? 'order_refund_flash' : 'order_cancel_flash';
    }
}

if (!function_exists('bvocr_flash_set')) {
    function bvocr_flash_set(string $requestKind, string $status, string $message, array $old = [], array $errors = []): void
    {
        $payload = [
            'request_kind' => $requestKind,
            'status' => $status,
            'message' => $message,
            'old' => $old,
            'errors' => $errors,
            'at' => bvocr_now(),
        ];

        $_SESSION['order_request_flash'] = $payload;
        $_SESSION[bvocr_flash_key($requestKind)] = $payload;

        if ($requestKind === 'refund') {
            $_SESSION['order_cancel_flash'] = $payload;
        } else {
            $_SESSION['order_refund_flash'] = $payload;
        }
    }
}

if (!function_exists('bvocr_flash_redirect')) {
    function bvocr_flash_redirect(string $requestKind, string $returnUrl, string $status, string $message, array $old = [], array $errors = []): void
    {
        bvocr_flash_set($requestKind, $status, $message, $old, $errors);
        bvocr_redirect($returnUrl);
    }
}

if (!function_exists('bvocr_csrf_scopes')) {
    function bvocr_csrf_scopes(string $requestKind): array
    {
        if ($requestKind === 'refund') {
            return ['order_request_form', 'order_refund_request', 'order_cancel_request'];
        }

        return ['order_request_form', 'order_cancel_request', 'order_refund_request'];
    }
}

if (!function_exists('bvocr_csrf_token')) {
    function bvocr_csrf_token(string $scope = 'order_request_form'): string
    {
        if (empty($_SESSION['_csrf_order_request'][$scope]) || !is_string($_SESSION['_csrf_order_request'][$scope])) {
            $_SESSION['_csrf_order_request'][$scope] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_order_request'][$scope];
    }
}

if (!function_exists('bvocr_verify_csrf')) {
    function bvocr_verify_csrf(?string $token, array $scopes): bool
    {
        if (!is_string($token) || $token === '') {
            return false;
        }

        foreach ($scopes as $scope) {
            $scope = trim((string) $scope);
            if ($scope === '') {
                continue;
            }

            $candidates = [
                $_SESSION['_csrf_order_request'][$scope] ?? null,
                $_SESSION['_csrf_order_cancel'][$scope] ?? null,
                $_SESSION['_csrf_order_refund'][$scope] ?? null,
                $_SESSION['csrf_token'] ?? null,
            ];

            foreach ($candidates as $candidate) {
                if (is_string($candidate) && $candidate !== '' && hash_equals($candidate, $token)) {
                    return true;
                }
            }
        }

        return false;
    }
}

if (!function_exists('bvocr_is_too_fast')) {
    function bvocr_is_too_fast($startedAt, int $minSeconds, array $scopes): bool
    {
        $postedStartedAt = is_numeric($startedAt) ? (int) $startedAt : 0;
        $effectiveStartedAt = $postedStartedAt;

        foreach ($scopes as $scope) {
            $scope = trim((string) $scope);
            if ($scope === '') {
                continue;
            }

            $candidates = [
                $_SESSION['_order_request_started_at'][$scope] ?? null,
                $_SESSION['_order_cancel_started_at'][$scope] ?? null,
                $_SESSION['_order_refund_started_at'][$scope] ?? null,
            ];

            foreach ($candidates as $candidate) {
                if (is_numeric($candidate)) {
                    $effectiveStartedAt = max($effectiveStartedAt, (int) $candidate);
                }
            }
        }

        if ($effectiveStartedAt <= 0) {
            return true;
        }

        return (time() - $effectiveStartedAt) < $minSeconds;
    }
}

if (!function_exists('bvocr_clear_started_at')) {
    function bvocr_clear_started_at(array $scopes): void
    {
        foreach ($scopes as $scope) {
            unset($_SESSION['_order_request_started_at'][$scope]);
            unset($_SESSION['_order_cancel_started_at'][$scope]);
            unset($_SESSION['_order_refund_started_at'][$scope]);
        }
    }
}

if (!function_exists('bvocr_current_user_id')) {
    function bvocr_current_user_id(): int
    {
        $candidates = [
            $_SESSION['user']['id'] ?? null,
            $_SESSION['auth_user']['id'] ?? null,
            $_SESSION['member']['id'] ?? null,
            $_SESSION['seller']['id'] ?? null,
            $_SESSION['admin']['id'] ?? null,
            $_SESSION['user_id'] ?? null,
            $_SESSION['member_id'] ?? null,
            $_SESSION['admin_id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return 0;
    }
}

if (!function_exists('bvocr_current_role')) {
    function bvocr_current_role(): string
    {
        $candidates = [
            $_SESSION['user']['role'] ?? null,
            $_SESSION['auth_user']['role'] ?? null,
            $_SESSION['member']['role'] ?? null,
            $_SESSION['seller']['role'] ?? null,
            $_SESSION['admin']['role'] ?? null,
            $_SESSION['role'] ?? null,
            $_SESSION['user_role'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $role = strtolower(trim((string) $candidate));
            if ($role !== '') {
                if (in_array($role, ['super_admin', 'superadmin', 'owner'], true)) {
                    return 'admin';
                }
                return $role;
            }
        }

        return 'guest';
    }
}

if (!function_exists('bvocr_login_url')) {
    function bvocr_login_url(string $returnUrl): string
    {
        $candidates = [
            '/login.php',
            '/member/login.php',
            'login.php',
            'member/login.php',
        ];

        foreach ($candidates as $candidate) {
            $full = $candidate[0] === '/' ? __DIR__ . $candidate : __DIR__ . '/' . $candidate;
            if (is_file($full)) {
                return $candidate . '?redirect=' . rawurlencode($returnUrl);
            }
        }

        return '/login.php?redirect=' . rawurlencode($returnUrl);
    }
}

if (!function_exists('bvocr_reason_code')) {
    function bvocr_reason_code(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        $allowed = [
            'changed_mind',
            'wrong_item',
            'duplicate_order',
            'payment_issue',
            'shipping_issue',
            'seller_delay',
            'mistake_order',
            'not_as_described',
            'damaged_item',
            'received_wrong_item',
            'other',
        ];

        return in_array($value, $allowed, true) ? $value : 'other';
    }
}

if (!function_exists('bvocr_reason_text')) {
    function bvocr_reason_text(?string $value): string
    {
        $value = trim((string) $value);
        $value = preg_replace("/\r\n|\r/u", "\n", $value ?? '');
        return mb_substr($value, 0, 3000);
    }
}

if (!function_exists('bvocr_reason_code_from_post')) {
    function bvocr_reason_code_from_post(): string
    {
        $candidates = [
            $_POST['reason_code'] ?? null,
            $_POST['cancel_reason_code'] ?? null,
            $_POST['refund_reason_code'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '') {
                return bvocr_reason_code($value);
            }
        }

        return 'other';
    }
}

if (!function_exists('bvocr_reason_text_from_post')) {
    function bvocr_reason_text_from_post(): string
    {
        $candidates = [
            $_POST['reason_text'] ?? null,
            $_POST['cancel_reason_text'] ?? null,
            $_POST['refund_reason_text'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $value = bvocr_reason_text($candidate);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

if (!function_exists('bvocr_detect_status_from_exception')) {
    function bvocr_detect_status_from_exception(Throwable $e): string
    {
        $message = strtolower(trim($e->getMessage()));

        if ($message === '') {
            return 'error';
        }

        $pairs = [
            'not found' => 'not_found',
            'not allowed' => 'not_allowed',
            'already exists' => 'duplicate',
            'already' => 'duplicate',
            'open cancel request' => 'duplicate',
            'open refund request' => 'duplicate',
            'csrf' => 'csrf',
            'token' => 'csrf',
            'required cancellation tables are missing' => 'db_missing',
            'required refund tables are missing' => 'db_missing',
            'refund tables are not ready' => 'db_missing',
            'missing' => 'db_missing',
            'invalid' => 'invalid',
        ];

        foreach ($pairs as $needle => $status) {
            if (strpos($message, $needle) !== false) {
                return $status;
            }
        }

        return 'error';
    }
}

if (!function_exists('bvocr_render_error_page')) {
    function bvocr_render_error_page(string $title, string $message, string $backUrl, string $backLabel = 'Back'): void
    {
        http_response_code(400);
        ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= bvocr_h($title); ?></title>
    <style>
        body{
            margin:0;
            min-height:100vh;
            font-family:Inter,Arial,sans-serif;
            background:linear-gradient(180deg,#06110c 0%, #040b08 100%);
            color:#0f172a;
            display:flex;
            align-items:center;
            justify-content:center;
            padding:24px;
        }
        .card{
            width:min(100%, 720px);
            background:#fff;
            border-radius:24px;
            padding:28px;
            box-shadow:0 24px 70px rgba(0,0,0,.22);
        }
        .eyebrow{
            display:inline-flex;
            align-items:center;
            padding:8px 12px;
            border-radius:999px;
            background:#fee2e2;
            color:#991b1b;
            font-size:12px;
            font-weight:900;
            letter-spacing:.04em;
            text-transform:uppercase;
        }
        h1{
            margin:16px 0 10px;
            font-size:34px;
            line-height:1.05;
        }
        p{
            margin:0 0 18px;
            color:#475569;
            line-height:1.8;
            font-size:15px;
        }
        .btn{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            min-height:48px;
            padding:0 18px;
            border-radius:14px;
            background:#253726;
            color:#fff;
            text-decoration:none;
            font-weight:900;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="eyebrow">Order Request</div>
        <h1><?= bvocr_h($title); ?></h1>
        <p><?= bvocr_h($message); ?></p>
        <a class="btn" href="<?= bvocr_h($backUrl); ?>"><?= bvocr_h($backLabel); ?></a>
    </div>
</body>
</html>
<?php
        exit;
    }
}

if (!function_exists('bvocr_db')) {
    function bvocr_db()
    {
        $candidates = [
            $GLOBALS['pdo'] ?? null,
            $GLOBALS['PDO'] ?? null,
            $GLOBALS['db'] ?? null,
            $GLOBALS['conn'] ?? null,
            $GLOBALS['mysqli'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate instanceof PDO || $candidate instanceof mysqli) {
                return $candidate;
            }
        }

        return null;
    }
}

if (!function_exists('bvocr_order_row')) {
    function bvocr_order_row(int $orderId): ?array
    {
        if ($orderId <= 0) {
            return null;
        }

        $db = bvocr_db();
        if (!$db) {
            return null;
        }

        try {
            if ($db instanceof PDO) {
                $stmt = $db->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
                $stmt->execute([$orderId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ?: null;
            }

            if ($db instanceof mysqli) {
                $stmt = mysqli_prepare($db, 'SELECT * FROM orders WHERE id = ? LIMIT 1');
                if (!$stmt) {
                    return null;
                }

                mysqli_stmt_bind_param($stmt, 'i', $orderId);
                if (!mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    return null;
                }

                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;

                if ($result) {
                    mysqli_free_result($result);
                }
                mysqli_stmt_close($stmt);

                return $row ?: null;
            }
        } catch (Throwable $e) {
            return null;
        }

        return null;
    }
}

if (!function_exists('bvocr_order_total')) {
    function bvocr_order_total(array $order): float
    {
        foreach (['total', 'grand_total', 'amount_total'] as $field) {
            if (isset($order[$field]) && $order[$field] !== '' && $order[$field] !== null && is_numeric($order[$field])) {
                return round((float) $order[$field], 2);
            }
        }

        $subtotal = isset($order['subtotal']) && is_numeric($order['subtotal']) ? (float) $order['subtotal'] : 0.0;
        $shipping = isset($order['shipping_amount']) && is_numeric($order['shipping_amount']) ? (float) $order['shipping_amount'] : 0.0;
        $discount = isset($order['discount_amount']) && is_numeric($order['discount_amount']) ? (float) $order['discount_amount'] : 0.0;

        return round(max(0, ($subtotal - $discount) + $shipping), 2);
    }
}

if (!function_exists('bvocr_cancel_source')) {
    function bvocr_cancel_source(string $role): string
    {
        if ($role === 'seller') {
            return 'seller';
        }

        if (function_exists('bvoc_is_admin_role') && bvoc_is_admin_role($role)) {
            return 'admin';
        }

        return 'buyer';
    }
}

if (!function_exists('bvocr_refund_source')) {
    function bvocr_refund_source(string $role): string
    {
        if ($role === 'seller') {
            return 'seller';
        }

        if (function_exists('bvoc_is_admin_role') && bvoc_is_admin_role($role)) {
            return 'admin';
        }

        return 'buyer_request';
    }
}

if (!function_exists('bvocr_refund_require_tables_ready')) {
    function bvocr_refund_require_tables_ready(): bool
    {
        $candidates = [
            'bv_order_refund_require_tables',
            'bvor_require_tables',
        ];

        foreach ($candidates as $fn) {
            if (function_exists($fn)) {
                return (bool) $fn();
            }
        }

        return is_file(__DIR__ . '/includes/order_refund.php');
    }
}

if (!function_exists('bvocr_refund_create_request')) {
    function bvocr_refund_create_request(array $payload): array
    {
        $candidates = [
            'bv_order_refund_create_request',
            'bv_order_refund_create',
            'bv_order_refund_create_from_cancellation',
        ];

        foreach ($candidates as $fn) {
            if (function_exists($fn)) {
                $result = $fn($payload);
                return is_array($result) ? $result : [];
            }
        }

        throw new RuntimeException('Refund helper create request function was not found.');
    }
}

if (!function_exists('bvocr_refund_result_id')) {
    function bvocr_refund_result_id(array $result): int
    {
        $candidates = [
            $result['refund_id'] ?? null,
            $result['id'] ?? null,
            $result['request_id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return 0;
    }
}

if (!function_exists('bvocr_message_label')) {
    function bvocr_message_label(string $requestKind, string $type): string
    {
        $requestLabel = $requestKind === 'refund' ? 'refund' : 'cancel';
        $requestLabelUc = ucfirst($requestLabel);

        $map = [
            'title_invalid_method' => 'Invalid request',
            'body_invalid_method' => "This page accepts {$requestLabel} requests by POST only.",
            'login_required' => "Please log in before requesting order {$requestLabel}.",
            'db_missing' => $requestKind === 'refund'
                ? 'Refund tables are not ready yet.'
                : 'Order cancel tables are not ready yet.',
            'db_missing_form' => $requestKind === 'refund'
                ? 'Refund tables are missing.'
                : 'Cancellation tables are missing.',
            'csrf' => 'Security token mismatch. Please refresh the page and try again.',
            'bot_blocked' => 'Request blocked.',
            'bot_fast' => 'Submission was too fast. Please try again.',
            'order_invalid' => 'Invalid order.',
            'reason_required' => $requestKind === 'refund'
                ? 'Please enter your refund reason.'
                : 'Please enter your cancellation reason.',
            'reason_short' => $requestKind === 'refund'
                ? 'Refund reason is too short.'
                : 'Cancellation reason is too short.',
            'invalid_fields' => 'Please correct the highlighted fields.',
            'submitted' => $requestKind === 'refund'
                ? 'Your refund request has been submitted successfully.'
                : 'Your cancel request has been submitted successfully.',
            'unable_submit' => $requestKind === 'refund'
                ? 'Unable to submit refund request.'
                : 'Unable to submit cancel request.',
            'duplicate' => $requestKind === 'refund'
                ? 'A refund request already exists for this order.'
                : 'A cancel request already exists for this order.',
            'not_allowed' => $requestKind === 'refund'
                ? 'This order cannot be refunded from your account at the moment.'
                : 'This order cannot be cancelled from your account at the moment.',
            'not_found' => 'Order not found.',
            'invalid' => $requestKind === 'refund'
                ? 'Invalid refund request.'
                : 'Invalid cancellation request.',
            'back_order' => 'Back to Order',
            'request_label' => $requestLabelUc,
        ];

        return $map[$type] ?? '';
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $orderId = isset($_GET['order_id']) && is_numeric($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
    $requestKind = bvocr_request_kind();
    $returnUrl = bvocr_get_return_url($orderId);

    bvocr_render_error_page(
        bvocr_message_label($requestKind, 'title_invalid_method'),
        bvocr_message_label($requestKind, 'body_invalid_method'),
        $returnUrl,
        bvocr_message_label($requestKind, 'back_order')
    );
}

$requestKind = bvocr_request_kind();
$orderId = isset($_POST['order_id']) && is_numeric($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
$returnUrl = bvocr_get_return_url($orderId);
$currentUserId = bvocr_current_user_id();
$currentRole = bvocr_current_role();
$scopes = bvocr_csrf_scopes($requestKind);

$old = [
    'request_kind' => $requestKind,
    'order_id' => (string) ($_POST['order_id'] ?? ''),
    'reason_code' => (string) ($_POST['reason_code'] ?? ($_POST['cancel_reason_code'] ?? ($_POST['refund_reason_code'] ?? ''))),
    'reason_text' => (string) ($_POST['reason_text'] ?? ($_POST['cancel_reason_text'] ?? ($_POST['refund_reason_text'] ?? ''))),
    'return_url' => (string) ($_POST['return_url'] ?? ''),
];

if (!bvoc_require_tables()) {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'db_missing',
        bvocr_message_label($requestKind, 'db_missing'),
        $old,
        ['form' => bvocr_message_label($requestKind, 'db_missing_form')]
    );
}

if ($requestKind === 'refund' && !bvocr_refund_require_tables_ready()) {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'db_missing',
        bvocr_message_label($requestKind, 'db_missing'),
        $old,
        ['form' => 'Refund tables are missing or the refund helper is not ready.']
    );
}

if ($currentUserId <= 0) {
    bvocr_flash_set(
        $requestKind,
        'login_required',
        bvocr_message_label($requestKind, 'login_required'),
        $old
    );
    bvocr_redirect(bvocr_login_url($returnUrl));
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (!bvocr_verify_csrf($csrfToken, $scopes)) {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'csrf',
        bvocr_message_label($requestKind, 'csrf'),
        $old,
        ['csrf' => 'Invalid security token.']
    );
}

$honeypot = trim((string) ($_POST['website'] ?? ($_POST['bot_honeypot'] ?? '')));
if ($honeypot !== '') {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'bot_blocked',
        bvocr_message_label($requestKind, 'bot_blocked'),
        [],
        []
    );
}

$startedAt = $_POST['form_started_at'] ?? '';
if (bvocr_is_too_fast($startedAt, 2, $scopes)) {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'bot_blocked',
        bvocr_message_label($requestKind, 'bot_fast'),
        $old,
        ['form' => 'Submission was too fast.']
    );
}

$reasonCode = bvocr_reason_code_from_post();
$reasonText = bvocr_reason_text_from_post();

$errors = [];
if ($orderId <= 0) {
    $errors['order_id'] = bvocr_message_label($requestKind, 'order_invalid');
}
if ($reasonText === '') {
    $errors['reason_text'] = bvocr_message_label($requestKind, 'reason_required');
} elseif (mb_strlen($reasonText) < 5) {
    $errors['reason_text'] = bvocr_message_label($requestKind, 'reason_short');
}

$order = bvocr_order_row($orderId);

if ($requestKind === 'refund' && !$order) {
    $errors['order_id'] = 'Order not found.';
}

if ($errors) {
    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        'invalid',
        bvocr_message_label($requestKind, 'invalid_fields'),
        $old,
        $errors
    );
}

try {
    $result = [];
    $cancellationId = 0;
    $refundId = 0;

    if ($requestKind === 'refund') {
        $cancelResult = bv_order_cancel_create_request([
            'order_id' => $orderId,
            'actor_user_id' => $currentUserId,
            'actor_role' => $currentRole,
            'cancel_source' => bvocr_cancel_source($currentRole),
            'cancel_reason_code' => $reasonCode,
            'cancel_reason_text' => $reasonText,
            'admin_note' => 'Created from buyer/seller refund request endpoint.',
        ]);

        $cancellationId = (int) ($cancelResult['cancellation_id'] ?? 0);

        $requestedAmount = $order ? bvocr_order_total($order) : 0.0;
        $refundPayload = [
            'order_id' => $orderId,
            'order_cancellation_id' => $cancellationId > 0 ? $cancellationId : null,
            'requested_by_user_id' => $currentUserId,
            'requested_by_role' => $currentRole,
            'actor_user_id' => $currentUserId,
            'actor_role' => $currentRole,
            'refund_source' => bvocr_refund_source($currentRole),
            'refund_reason_code' => $reasonCode,
            'refund_reason_text' => $reasonText,
            'requested_refund_amount' => $requestedAmount,
            'admin_note' => '',
            'internal_note' => 'Created from order_cancel_request.php with request_kind=refund',
        ];

        $result = bvocr_refund_create_request($refundPayload);
        $refundId = bvocr_refund_result_id($result);

        if ($refundId <= 0) {
            throw new RuntimeException('Refund request was created without a valid refund id.');
        }

        $nextUrl = bvocr_build_url($returnUrl, [
            'refund' => 'requested',
            'refund_id' => $refundId,
            'cancellation_id' => $cancellationId > 0 ? $cancellationId : null,
        ]);

        $payload = [
            'request_kind' => 'refund',
            'status' => 'requested',
            'message' => bvocr_message_label('refund', 'submitted'),
            'old' => [],
            'errors' => [],
            'refund_id' => $refundId,
            'cancellation_id' => $cancellationId,
            'at' => bvocr_now(),
        ];

        $_SESSION['order_request_flash'] = $payload;
        $_SESSION['order_refund_flash'] = $payload;
        $_SESSION['order_cancel_flash'] = $payload;

        bvocr_clear_started_at($scopes);
        bvocr_redirect($nextUrl);
    }

    $result = bv_order_cancel_create_request([
        'order_id' => $orderId,
        'actor_user_id' => $currentUserId,
        'actor_role' => $currentRole,
        'cancel_source' => bvocr_cancel_source($currentRole),
        'cancel_reason_code' => $reasonCode,
        'cancel_reason_text' => $reasonText,
        'admin_note' => '',
    ]);

    $cancellationId = (int) ($result['cancellation_id'] ?? 0);
    $nextUrl = bvocr_build_url($returnUrl, [
        'cancel' => 'requested',
        'cancellation_id' => $cancellationId > 0 ? $cancellationId : null,
    ]);

    $payload = [
        'request_kind' => 'cancel',
        'status' => 'requested',
        'message' => bvocr_message_label('cancel', 'submitted'),
        'old' => [],
        'errors' => [],
        'cancellation_id' => $cancellationId,
        'at' => bvocr_now(),
    ];

    $_SESSION['order_request_flash'] = $payload;
    $_SESSION['order_cancel_flash'] = $payload;
    $_SESSION['order_refund_flash'] = $payload;

    bvocr_clear_started_at($scopes);
    bvocr_redirect($nextUrl);
} catch (Throwable $e) {
    $status = bvocr_detect_status_from_exception($e);
    $message = bvocr_message_label($requestKind, 'unable_submit');

    if ($status === 'duplicate') {
        $message = bvocr_message_label($requestKind, 'duplicate');
    } elseif ($status === 'not_allowed') {
        $message = bvocr_message_label($requestKind, 'not_allowed');
    } elseif ($status === 'not_found') {
        $message = bvocr_message_label($requestKind, 'not_found');
    } elseif ($status === 'db_missing') {
        $message = bvocr_message_label($requestKind, 'db_missing');
    } elseif ($status === 'invalid') {
        $message = bvocr_message_label($requestKind, 'invalid');
    }

    bvocr_flash_redirect(
        $requestKind,
        $returnUrl,
        $status,
        $message,
        $old,
        ['form' => $e->getMessage()]
    );
}
?>