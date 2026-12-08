<?php

define('QLBANHANG_NO_SESSION', true);

require_once __DIR__ . '/functions.php';

// Giai phong session neu dang hoat dong
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Xu ly giao dich het han tu Terminal
if (PHP_SAPI === 'cli') {

    if (($argv[1] ?? '') === 'expire') {

        echo 'Da xu ly: '
            . expireDemoPayments()
            . " giao dich het han.\n";
    }

    exit;
}

header('Content-Type: application/json; charset=utf-8');

// ========================================
// HAM TRA VE KET QUA JSON
// ========================================

function webhookResponse($status, $message)
{
    http_response_code($status);

    echo json_encode([
        'success' => $status >= 200 && $status < 300,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// Demo chi chap nhan ket noi cuc bo
if (!in_array(
    $_SERVER['REMOTE_ADDR'] ?? '',
    ['127.0.0.1', '::1'],
    true
)) {
    webhookResponse(403, 'Demo only');
}

// Chi chap nhan POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    webhookResponse(405, 'Method not allowed');
}

$inTransaction = false;

try {

    // ========================================
    // 1. NHAN DU LIEU JSON
    // ========================================

    $raw = file_get_contents(
        'php://input',
        false,
        null,
        0,
        65537
    );

    if (!$raw || strlen($raw) > 65536) {
        webhookResponse(400, 'Invalid body');
    }

    $payload = json_decode(
        $raw,
        true,
        32,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($payload)) {

        webhookResponse(400, 'Invalid payload');
    }

    $data = $payload['data'] ?? null;

    $signature = $payload['signature'] ?? '';

    if (!is_array($data) ||
        !is_string($signature) ||
        !preg_match('/^[a-f0-9]{64}$/', $signature)) {

        webhookResponse(400, 'Invalid payload');
    }

    // ========================================
    // 2. KIEM TRA DU LIEU THANH TOAN
    // ========================================

    if (
        !is_int($data['orderCode'] ?? null) ||
        $data['orderCode'] <= 0 ||

        !is_int($data['amount'] ?? null) ||
        $data['amount'] <= 0 ||
        $data['amount'] > 1000000000 ||

        !is_string($data['currency'] ?? null) ||
        !preg_match('/^[A-Z]{3}$/', $data['currency']) ||

        !is_string($data['paymentLinkId'] ?? null) ||
        !preg_match(
            '/^[a-f0-9]{32}$/',
            $data['paymentLinkId']
        ) ||

        !is_string($data['reference'] ?? null) ||
        !preg_match(
            '/^[A-Z0-9a-z_-]{1,100}$/',
            $data['reference']
        ) ||

        !in_array(
            $data['code'] ?? '',
            ['00', '99'],
            true
        ) ||

        count($data) !== 6
    ) {

        webhookResponse(
            400,
            'Invalid payment data'
        );
    }

    // ========================================
    // 3. XAC MINH CHU KY HMAC-SHA256
    // ========================================

    $expectedSignature = demoSign($data);

    if (!hash_equals(
        $expectedSignature,
        $signature
    )) {

        webhookResponse(
            401,
            'Invalid signature'
        );
    }

    // ========================================
    // 4. TIM DON HANG
    // ========================================

    $gatewayCode = $data['orderCode'];

    $stmt = $conn->prepare(
        "SELECT order_id
         FROM payments
         WHERE gateway_order_code = ?
         AND provider = 'demo'"
    );

    $stmt->bind_param('i', $gatewayCode);

    $stmt->execute();

    $found = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$found) {

        webhookResponse(
            404,
            'Payment not found'
        );
    }

    $orderId = (int) $found['order_id'];

    // Bat dau transaction
    $conn->begin_transaction();

    $inTransaction = true;

    // ========================================
    // 5. KHOA DON HANG VA GIAO DICH
    // ========================================

    $stmt = $conn->prepare(
        "SELECT *
         FROM orders
         WHERE id = ?
         FOR UPDATE"
    );

    $stmt->bind_param('i', $orderId);

    $stmt->execute();

    $order = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $payment = getDemoPayment(
        $orderId,
        true
    );

    if (!$order ||
        !$payment ||
        $order['payment_method'] !== 'online') {

        throw new DomainException(
            'Invalid order'
        );
    }

    $paymentId = (int) $payment['id'];

    $reference = $data['reference'];

    // ========================================
    // 6. KIEM TRA WEBHOOK TRUNG LAP
    // ========================================

    $stmt = $conn->prepare(
        "SELECT result, payload
         FROM payment_events
         WHERE payment_id = ?
         AND event_key = ?"
    );

    $stmt->bind_param(
        'is',
        $paymentId,
        $reference
    );

    $stmt->execute();

    $previous = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if ($previous) {

        $previousData = json_decode(
            $previous['payload'],
            true
        );

        if (!is_array($previousData) ||
            !hash_equals(
                demoSign($previousData),
                $expectedSignature
            )) {

            $conn->rollback();

            $inTransaction = false;

            webhookResponse(
                409,
                'Conflicting event'
            );
        }

        $conn->commit();

        $inTransaction = false;

        webhookResponse(
            $previous['result'] === 'rejected'
                ? 422 : 200,
            'Duplicate event'
        );
    }

    // ========================================
    // 7. DOI CHIEU THONG TIN GIAO DICH
    // ========================================

    if (

        (int) $payment['gateway_order_code']
            !== $gatewayCode ||

        $payment['payment_link_id']
            !== $data['paymentLinkId'] ||

        (int) $payment['amount']
            !== $data['amount'] ||

        (int) $order['total']
            !== $data['amount'] ||

        $payment['currency']
            !== $data['currency']

    ) {

        recordDemoEvent(
            $paymentId,
            $data,
            'rejected'
        );

        $conn->commit();

        $inTransaction = false;

        webhookResponse(
            422,
            'Payment information mismatch'
        );
    }

    // ========================================
    // 8. KIEM TRA GIAO DICH DA KET THUC
    // ========================================

    if ($payment['status'] !== 'pending') {

        recordDemoEvent(
            $paymentId,
            $data,
            'ignored'
        );

        $conn->commit();

        $inTransaction = false;

        webhookResponse(
            200,
            'Payment already closed'
        );
    }

    // ========================================
    // 9. KIEM TRA THOI HAN
    // ========================================

    if ((int) $payment['expires_at'] <= time()) {

        closeDemoPayment(
            $order,
            $payment,
            'expired'
        );

        recordDemoEvent(
            $paymentId,
            $data,
            'ignored'
        );

        $conn->commit();

        $inTransaction = false;

        webhookResponse(
            200,
            'Payment expired'
        );
    }

    // Kiem tra trang thai don hang
    if ($order['status'] !== 'pending' ||
        $order['payment_status'] !== 'unpaid') {

        throw new DomainException(
            'Invalid order state'
        );
    }

    // ========================================
    // 10. XU LY KET QUA THANH TOAN
    // ========================================

    if ($data['code'] === '00') {

        // Thanh toan thanh cong
        $stmt = $conn->prepare(
            "UPDATE payments
             SET status = 'paid',
                 transaction_ref = ?,
                 paid_at = NOW()
             WHERE id = ?
             AND status = 'pending'"
        );

        $stmt->bind_param(
            'si',
            $reference,
            $paymentId
        );

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {

            throw new DomainException(
                'Payment state changed'
            );
        }

        $stmt->close();

        // Cap nhat don hang da thanh toan
        $stmt = $conn->prepare(
            "UPDATE orders
             SET payment_status = 'paid'
             WHERE id = ?"
        );

        $stmt->bind_param('i', $orderId);

        $stmt->execute();

        $stmt->close();

    } else {

        // Thanh toan that bai
        closeDemoPayment(
            $order,
            $payment,
            'failed'
        );
    }

    // ========================================
    // 11. LUU NHAT KY WEBHOOK
    // ========================================

    recordDemoEvent(
        $paymentId,
        $data,
        'applied'
    );

    // ========================================
    // 12. HOAN TAT TRANSACTION
    // ========================================

    $conn->commit();

    $inTransaction = false;

    webhookResponse(
        200,
        'Payment processed'
    );

// ============================================
// 13. XU LY NGOAI LE VA ROLLBACK
// ============================================

} catch (JsonException | InvalidArgumentException $ex) {

    if ($inTransaction) {

        $conn->rollback();
    }

    webhookResponse(
        400,
        'Invalid JSON or data'
    );

} catch (DomainException $ex) {

    if ($inTransaction) {

        $conn->rollback();
    }

    webhookResponse(
        409,
        $ex->getMessage()
    );

} catch (Throwable $ex) {

    if ($inTransaction) {

        $conn->rollback();
    }

    error_log($ex->getMessage());

    webhookResponse(
        500,
        'Internal server error'
    );
}