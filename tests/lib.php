<?php

declare(strict_types=1);

// Minimal assertion helpers: no PHPUnit, because Hostinger shared hosting
// has no Composer step and these must run with plain `php`.

$GLOBALS['__checks'] = ['pass' => 0, 'fail' => 0];

function check(string $name, bool $ok, mixed $detail = null): void
{
    if ($ok) {
        $GLOBALS['__checks']['pass']++;
        echo "  ok   {$name}\n";
        return;
    }
    $GLOBALS['__checks']['fail']++;
    echo "  FAIL {$name}\n";
    if ($detail !== null) {
        echo '       ' . str_replace("\n", "\n       ", json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . "\n";
    }
}

function finish(): never
{
    $c = $GLOBALS['__checks'];
    echo "\n{$c['pass']} passed, {$c['fail']} failed\n";
    exit($c['fail'] > 0 ? 1 : 0);
}
