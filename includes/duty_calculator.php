<?php

declare(strict_types=1);

/**
 * Landed cost of an import under the Indian Customs Tariff. Pure function,
 * shared by api/calc.php and the older ajax/calculator.php.
 *
 *   Assessable value (AV) = (FOB + freight + insurance) x exchange rate
 *   BCD  = AV x BCD%
 *   SWS  = BCD x SWS%            (Social Welfare Surcharge, on BCD)
 *   AIDC = AV x AIDC%
 *   IGST = (AV + BCD + SWS + AIDC) x IGST%
 *
 * When freight or insurance is not known, the Customs Valuation Rules,
 * 2007 (rule 10(2)) take 20% and 1.125% of FOB; pass null to use them.
 *
 * @param array{fob: float, freight?: ?float, insurance?: ?float, exchange_rate: float,
 *              bcd_rate: float, sws_rate?: float, igst_rate?: ?float, aidc_rate?: float,
 *              old_bcd_rate?: ?float} $in
 */
function calculate_landed_cost(array $in): array
{
    $fob = (float) $in['fob'];
    if ($fob <= 0) {
        throw new InvalidArgumentException('FOB value must be greater than zero.');
    }
    $fx = (float) $in['exchange_rate'];
    if ($fx <= 0) {
        throw new InvalidArgumentException('Exchange rate must be greater than zero.');
    }

    $notes = [];
    $freight = $in['freight'] ?? null;
    if ($freight === null) {
        $freight = round($fob * 0.20, 2);
        $notes[] = 'Freight not given: taken as 20% of FOB (Customs Valuation Rules, rule 10(2)).';
    }
    $insurance = $in['insurance'] ?? null;
    if ($insurance === null) {
        $insurance = round($fob * 0.01125, 2);
        $notes[] = 'Insurance not given: taken as 1.125% of FOB (Customs Valuation Rules, rule 10(2)).';
    }

    $bcdRate = (float) $in['bcd_rate'];
    $swsRate = (float) ($in['sws_rate'] ?? 10.0);
    $aidcRate = (float) ($in['aidc_rate'] ?? 0.0);
    $igstRate = $in['igst_rate'] ?? null;
    foreach (['bcd_rate' => $bcdRate, 'sws_rate' => $swsRate, 'aidc_rate' => $aidcRate, 'igst_rate' => $igstRate] as $k => $v) {
        if ($v !== null && ($v < 0 || $v > 300)) {
            throw new InvalidArgumentException("{$k} must be between 0 and 300.");
        }
    }
    if ($igstRate === null) {
        $notes[] = 'IGST not given: IGST is left out of the total.';
    }

    $cifForeign = round($fob + (float) $freight + (float) $insurance, 2);
    $av = round($cifForeign * $fx, 2);

    $duties = static function (float $bcdPct) use ($av, $swsRate, $aidcRate, $igstRate): array {
        $bcd = round($av * $bcdPct / 100, 2);
        $sws = round($bcd * $swsRate / 100, 2);
        $aidc = round($av * $aidcRate / 100, 2);
        $igstBase = round($av + $bcd + $sws + $aidc, 2);
        $igst = $igstRate === null ? 0.0 : round($igstBase * (float) $igstRate / 100, 2);
        $total = round($bcd + $sws + $aidc + $igst, 2);

        return compact('bcd', 'sws', 'aidc', 'igstBase', 'igst', 'total');
    };

    $now = $duties($bcdRate);
    $landed = round($av + $now['total'], 2);

    $result = [
        'fob' => $fob,
        'freight' => (float) $freight,
        'insurance' => (float) $insurance,
        'cif_foreign' => $cifForeign,
        'exchange_rate' => $fx,
        'assessable_value_inr' => $av,
        'breakdown' => [
            'bcd' => ['rate' => $bcdRate, 'amount_inr' => $now['bcd']],
            'sws' => ['rate' => $swsRate, 'amount_inr' => $now['sws']],
            'aidc' => ['rate' => $aidcRate, 'amount_inr' => $now['aidc']],
            'igst' => ['rate' => $igstRate === null ? null : (float) $igstRate, 'base_inr' => $now['igstBase'], 'amount_inr' => $now['igst']],
        ],
        'total_duty_inr' => $now['total'],
        'landed_cost_inr' => $landed,
        'landed_cost_foreign' => round($landed / $fx, 2),
        'effective_duty_pct' => $av > 0 ? round($now['total'] / $av * 100, 2) : 0.0,
        // Duty that cannot be claimed back as input tax credit (BCD+SWS+AIDC).
        'non_creditable_duty_inr' => round($now['bcd'] + $now['sws'] + $now['aidc'], 2),
        'notes' => $notes,
        'delta' => null,
    ];

    $old = $in['old_bcd_rate'] ?? null;
    if ($old !== null) {
        $before = $duties((float) $old);
        $diff = round($now['total'] - $before['total'], 2);
        $result['delta'] = [
            'old_bcd_rate' => (float) $old,
            'old_total_duty_inr' => $before['total'],
            'old_landed_cost_inr' => round($av + $before['total'], 2),
            'duty_change_inr' => $diff,
            'landed_cost_change_pct' => ($av + $before['total']) > 0 ? round($diff / ($av + $before['total']) * 100, 2) : 0.0,
            'direction' => $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'same'),
        ];
    }

    return $result;
}
