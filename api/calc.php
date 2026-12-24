<?php

declare(strict_types=1);

/**
 * POST /api/calc.php  (JSON body)
 *   hs_code         optional; when given, missing rates come from the tariff data
 *   fob             required, in the invoice currency
 *   freight         optional (null = 20% of FOB), insurance optional (null = 1.125% of FOB)
 *   exchange_rate   required, CBIC-notified rate for the invoice currency
 *   bcd_rate, sws_rate, aidc_rate, igst_rate   optional overrides, in %
 *   old_bcd_rate    optional, to see what a BCD change does
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../includes/duty_calculator.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Use POST with a JSON body.', 405, 'METHOD_NOT_ALLOWED');
}

$in = json_body();
$numOrNull = static function (string $key) use ($in): ?float {
    if (! array_key_exists($key, $in) || $in[$key] === null || $in[$key] === '') {
        return null;
    }
    if (! is_numeric($in[$key])) {
        json_error("{$key} must be a number.", 422, 'VALIDATION_ERROR');
    }

    return (float) $in[$key];
};

$item = null;
$warnings = [];
if (! empty($in['hs_code'])) {
    $item = tariff_find(api_db(), (string) $in['hs_code']);
    if ($item === null) {
        $warnings[] = 'HS code not found in the tariff data, so only the rates you entered are used.';
    }
}
$rates = $item['rates'] ?? null;

$bcd = $numOrNull('bcd_rate') ?? ($rates['bcd'] ?? null);
if ($bcd === null) {
    json_error('Give bcd_rate, or an hs_code that is in the tariff data.', 422, 'VALIDATION_ERROR');
}
$igst = $numOrNull('igst_rate') ?? ($rates !== null && $rates['igst_verified'] ? $rates['igst'] : null);

if ($rates !== null) {
    if (in_array($rates['bcd_kind'], ['specific', 'compound'], true) && $numOrNull('bcd_rate') === null) {
        $warnings[] = "The tariff rate is \"{$rates['bcd_text']}\". Only the percentage part is used; add the per-unit duty yourself.";
    }
    if (! $rates['igst_verified'] && $numOrNull('igst_rate') === null) {
        $warnings[] = 'IGST for this code is not verified yet, so it is left out. Enter the IGST rate to include it.';
    }
    $warnings[] = 'BCD is the tariff (standard) rate. An exemption notification may lower it for your goods.';
}

try {
    $result = calculate_landed_cost([
        'fob' => $numOrNull('fob') ?? 0,
        'freight' => $numOrNull('freight'),
        'insurance' => $numOrNull('insurance'),
        'exchange_rate' => $numOrNull('exchange_rate') ?? 0,
        'bcd_rate' => $bcd,
        'sws_rate' => $numOrNull('sws_rate') ?? ($rates['sws'] ?? 10.0),
        'aidc_rate' => $numOrNull('aidc_rate') ?? ($rates['aidc'] ?? 0.0),
        'igst_rate' => $igst,
        'old_bcd_rate' => $numOrNull('old_bcd_rate'),
    ]);
} catch (InvalidArgumentException $e) {
    json_error($e->getMessage(), 422, 'VALIDATION_ERROR');
}

json_response(['status' => 'ok', 'hs' => $item, 'result' => $result, 'warnings' => $warnings]);
