<?php

declare(strict_types=1);

// Run: php tests/tariff_parser_test.php   (exits 1 on any failure)

require_once __DIR__ . '/../includes/tariff_parser.php';
require_once __DIR__ . '/lib.php';

$parsed = parse_cbic_tariff_text(file_get_contents(__DIR__ . '/fixtures/cbic_layout_sample.txt'), 'sample');
$byCode = [];
foreach ($parsed['items'] as $item) {
    $byCode[$item['code']] = $item;
}

check('nine tariff items found', count($parsed['items']) === 9, array_keys($byCode));
check('notes before the first heading are ignored', ! isset($byCode['0301.00.00']));

$i = $byCode['0101.21.00'];
check('ad valorem rate', $i['rate']['kind'] === 'ad_valorem' && $i['rate']['ad_valorem'] === 30.0, $i['rate']);
check('unit read', $i['unit'] === 'u', $i['unit']);
check('chapter and heading', $i['chapter'] === 1 && $i['heading'] === '0101');
check('description path keeps context', $i['description_path'] === 'Live horses, asses, mules and hinnies > Horses > Pure-bred breeding animals', $i['description_path']);

$i = $byCode['0101.29.90'];
check('"Other" gets its parents', $i['description_path'] === 'Live horses, asses, mules and hinnies > Horses > Other > Other', $i['description_path']);

$i = $byCode['0101.30.10'];
check('Free is zero ad valorem', $i['rate']['kind'] === 'free' && $i['rate']['ad_valorem'] === 0.0, $i['rate']);
check('context resets under a new sub-heading', $i['description_path'] === 'Live horses, asses, mules and hinnies > Asses > Pure-bred breeding animals', $i['description_path']);

$i = $byCode['0101.90.30'];
check('preferential rate kept', $i['preferential_text'] === '20%', $i['preferential_text']);
check('wrapped description joined', str_ends_with($i['description'], 'kept for draught purposes'), $i['description']);

$i = $byCode['0102.21.10'];
check('rate on a later line is found', $i['rate']['ad_valorem'] === 30.0, $i);
check('long wrapped description joined', str_contains($i['description'], 'wraps onto a second line'), $i['description']);
check('new heading resets context', str_starts_with($i['description_path'], 'Live bovine animals > '), $i['description_path']);

$i = $byCode['0102.29.90'];
check('compound rate', $i['rate']['kind'] === 'compound' && $i['rate']['ad_valorem'] === 20.0, $i['rate']);
check('compound rate text completed', str_contains($i['rate']['text'], 'whichever is higher'), $i['rate']['text']);

$i = $byCode['0102.39.00'];
check('specific rate has no ad valorem part', $i['rate']['kind'] === 'specific' && $i['rate']['ad_valorem'] === null, $i['rate']);

check('rate parser: 7.5%', parse_tariff_rate('7.5%')['ad_valorem'] === 7.5);
check('rate parser rejects junk', (function () { try { parse_tariff_rate('abc'); return false; } catch (InvalidArgumentException) { return true; } })());

$csv = parse_tariff_csv(__DIR__ . '/fixtures/tariff_sample.csv');
check('csv: two good rows', count($csv['items']) === 2, $csv['items']);
check('csv: two warnings', count($csv['warnings']) === 2, $csv['warnings']);
check('csv: code formatted', $csv['items'][0]['code'] === '8517.13.00' && $csv['items'][1]['rate']['kind'] === 'free');

$map = ['85' => ['rate' => 18.0, 'source_ref' => 'a'], '8517' => ['rate' => 5.0, 'source_ref' => 'b']];
krsort($map, SORT_STRING);
check('igst longest prefix wins', igst_for_code('85171300', $map)['rate'] === 5.0);
check('igst falls back to chapter', igst_for_code('85044010', $map)['rate'] === 18.0);
check('igst none', igst_for_code('01012100', $map) === null);

finish();
