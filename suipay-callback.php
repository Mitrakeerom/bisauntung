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
if ($type === 'payout') {
    // Notifikasi penarikan (withdraw) ke rekening bank / e-wallet.
    $refW = (string) ($payload['merOrderNo'] ?? '');
    if ($refW === '' || !suipay_tarik_ada()) {
        echo 'success';
        exit;
    }
    $feeW = (int) round((float) ($payload['fee'] ?? 0));
    $amtW = (int) round((float) ($payload['amount'] ?? 0));
    try {
        $resW = suipay_tarik_terapkan($refW, (int) ($payload['orderStatus'] ?? 0), [
            'fee'            => $feeW,
            'total_debit'    => $feeW > 0 ? $amtW + $feeW : 0,
            'transaction_id' => (string) ($payload['orderNo'] ?? ''),
        ]);
    } catch (Throwable $e) {
        error_log('[bisauntung] webhook payout SUI PAY gagal diproses: ' . $e->getMessage());
        http_response_code(500);
        echo 'error';
        exit;
    }
    if (!$resW['ok']) {
        error_log('[bisauntung] webhook payout SUI PAY: ' . $resW['pesan']);
    }
    echo 'success';
    exit;
}
if ($type !== 'payin') {
    echo 'success'; // jenis notifikasi lain tidak dipakai situs ini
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
