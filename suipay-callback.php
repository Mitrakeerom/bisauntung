<?php
/**
 * BisaUntung.com — webhook SUI PAY (callback_url).
 * SUI PAY mengirim POST JSON saat status pembayaran berubah. Signature diverifikasi dengan
 * Webhook Signing Secret; balasan "success" (HTTP 200) menghentikan pengiriman ulang.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo 'method not allowed';
    exit;
}

$raw     = (string) file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST; // cadangan bila dikirim sebagai form
}
if (!is_array($payload) || $payload === []) {
    http_response_code(400);
    echo 'bad request';
    exit;
}

if (!suipay_tanda_sah($payload, suipay_webhook_secret())) {
    error_log('[bisauntung] webhook SUI PAY ditolak: signature tidak valid (merOrderNo=' . substr((string) ($payload['merOrderNo'] ?? ''), 0, 64) . ')');
    http_response_code(401);
    echo 'invalid signature';
    exit;
}

$type = (string) ($payload['type'] ?? 'payin');
if ($type !== 'payin') {
    echo 'success'; // payout tidak dipakai situs ini
    exit;
}
if (strtoupper((string) ($payload['currency'] ?? 'IDR')) !== 'IDR') {
    log_add('pembayaran', 'PERLU DICEK: webhook SUI PAY ' . substr((string) ($payload['merOrderNo'] ?? ''), 0, 64) . ' memakai mata uang ' . substr((string) $payload['currency'], 0, 8) . ' (bukan IDR) — tidak diproses.');
    echo 'success';
    exit;
}

$ref = (string) ($payload['merOrderNo'] ?? '');
try {
    $res = suipay_terapkan(
        $ref,
        (int) ($payload['orderStatus'] ?? 0),
        (int) round((float) ($payload['realAmount'] ?? 0))
    );
} catch (Throwable $e) {
    // Balas gagal agar SUI PAY mengirim ulang.
    error_log('[bisauntung] webhook SUI PAY gagal diproses: ' . $e->getMessage());
    http_response_code(500);
    echo 'error';
    exit;
}
if (!$res['ok']) {
    error_log('[bisauntung] webhook SUI PAY: ' . $res['pesan']);
}
echo 'success';
