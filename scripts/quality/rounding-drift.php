<?php

require 'vendor/autoload.php';
use Tests\Support\Grading\GradingOracle as O;

mt_srand(7);
foreach ([0, 2] as $d) {
    $n = 200000;
    $flipUp = 0;
    $flipDown = 0;
    $maxDiff = O::q(0);
    $diffCount = 0;
    for ($i = 0; $i < $n; $i++) {
        $m = fn () => ['state' => 'scored', 'score' => (string) mt_rand(0, 100)];
        $t1 = [$m(), $m()];
        $t2 = [$m(), $m()];
        $mid = $m();
        $fin = $m();
        $r = O::subject($t1, $mid, $t2, $fin, $d, '50', null, []);
        $p = fn ($x) => O::parse($x['score']);
        $e1 = O::divInt(O::add($p($t1[0]), $p($t1[1])), 2);
        $e2 = O::divInt(O::add($p($t2[0]), $p($t2[1])), 2);
        $cw = O::divInt(O::add(O::add($e1, $p(['score' => $mid['score']])), $e2), 3);
        $exact = O::divInt(O::add($cw, O::parse($fin['score'])), 2);
        $exactR = O::roundHalfUp($exact, $d);
        $node = O::parse($r['finalScore']);
        $diff = O::sub($node, $exactR);
        if (O::cmp($diff, O::q(0)) !== 0) {
            $diffCount++;
        }
        $ad = O::cmp($diff, O::q(0)) < 0 ? O::sub(O::q(0), $diff) : $diff;
        if (O::cmp($ad, $maxDiff) > 0) {
            $maxDiff = $ad;
        }
        $pn = O::cmp($node, O::q(50)) >= 0;
        $pe = O::cmp($exactR, O::q(50)) >= 0;
        if ($pn && ! $pe) {
            $flipUp++;
        } if (! $pn && $pe) {
            $flipDown++;
        }
    }
    printf("decimals=%d cases=%d differ=%d (%.2f%%) max|diff|=%s pass-by-node-only=%d fail-by-node-only=%d\n", $d, $n, $diffCount, 100 * $diffCount / $n, O::format(O::roundHalfUp($maxDiff, 2), 2), $flipUp, $flipDown);
}
