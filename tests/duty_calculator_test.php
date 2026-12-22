<?php

declare(strict_types=1);

// Run: php tests/duty_calculator_test.php

require_once __DIR__ . '/../includes/duty_calculator.php';
require_once __DIR__ . '/lib.php';

// The worked example in the GTT plan: AV Rs 10,40,000, BCD 20%, SWS 10%,
// IGST 18% gives a landed cost of Rs 14,97,184.
$r = calculate_landed_cost([
    'fob' => 1040000, 'freight' => 0, 'insurance' => 0, 'exchange_rate' => 1,
    'bcd_rate' => 20, 'sws_rate' => 10, 'igst_rate' => 18, 'aidc_rate' => 0,
]);
check('assessable value', $r['assessable_value_inr'] === 1040000.0, $r);
check('BCD 20%', $r['breakdown']['bcd']['amount_inr'] === 208000.0);
check('SWS is 10% of BCD', $r['breakdown']['sws']['amount_inr'] === 20800.0);
check('IGST on AV + BCD + SWS', $r['breakdown']['igst']['amount_inr'] === 228384.0, $r['breakdown']['igst']);
check('total duty', $r['total_duty_inr'] === 457184.0, $r['total_duty_inr']);
check('landed cost Rs 14,97,184', $r['landed_cost_inr'] === 1497184.0, $r['landed_cost_inr']);
check('effective duty %', $r['effective_duty_pct'] === 43.96, $r['effective_duty_pct']);
check('non-creditable duty is BCD + SWS', $r['non_creditable_duty_inr'] === 228800.0);

$r = calculate_landed_cost(['fob' => 1000, 'exchange_rate' => 80, 'bcd_rate' => 10, 'igst_rate' => 18]);
check('freight defaults to 20% of FOB', $r['freight'] === 200.0);
check('insurance defaults to 1.125% of FOB', $r['insurance'] === 11.25);
check('defaults are explained', count($r['notes']) === 2, $r['notes']);
check('AV in rupees', $r['assessable_value_inr'] === 96900.0, $r['assessable_value_inr']);

$r = calculate_landed_cost(['fob' => 1000, 'freight' => 0, 'insurance' => 0, 'exchange_rate' => 1, 'bcd_rate' => 10, 'igst_rate' => null]);
check('no IGST: left out and said so', $r['breakdown']['igst']['amount_inr'] === 0.0 && str_contains(implode(' ', $r['notes']), 'IGST'));

$r = calculate_landed_cost(['fob' => 1000, 'freight' => 0, 'insurance' => 0, 'exchange_rate' => 1, 'bcd_rate' => 20, 'igst_rate' => 18, 'old_bcd_rate' => 10]);
check('delta: duty went up', $r['delta']['direction'] === 'up' && $r['delta']['duty_change_inr'] > 0, $r['delta']);
// 10 points of BCD on 1000 = 100, +10 SWS, and IGST on those 110 = 19.80
check('delta amount', $r['delta']['duty_change_inr'] === 129.8, $r['delta']['duty_change_inr']);

$r = calculate_landed_cost(['fob' => 1000, 'freight' => 0, 'insurance' => 0, 'exchange_rate' => 1, 'bcd_rate' => 10, 'aidc_rate' => 5, 'igst_rate' => 18]);
check('AIDC on AV and in the IGST base', $r['breakdown']['aidc']['amount_inr'] === 50.0 && $r['breakdown']['igst']['base_inr'] === 1160.0, $r['breakdown']);

foreach ([['fob' => 0], ['exchange_rate' => 0], ['bcd_rate' => -1], ['igst_rate' => 500]] as $bad) {
    $ok = false;
    try {
        calculate_landed_cost($bad + ['fob' => 100, 'exchange_rate' => 1, 'bcd_rate' => 10]);
    } catch (InvalidArgumentException) {
        $ok = true;
    }
    check('rejects ' . json_encode($bad), $ok);
}

finish();
