<?php

// Plain-PHP tests for the pure eligibility decision. No Flarum needed:
//   php tests/run.php

require __DIR__.'/../src/PollGuardDecision.php';

use Hooey\PollGuard\PollGuardDecision;

$failures = 0;

function check(string $label, mixed $actual, mixed $expected): void
{
    global $failures;

    if ($actual !== $expected) {
        $failures++;
        fwrite(STDERR, "FAIL: $label — expected ".var_export($expected, true).", got ".var_export($actual, true)."\n");
    } else {
        echo "ok: $label\n";
    }
}

// Committee tag 2, allowed 认证住户=5/业委会成员=20, denied 物业=21/商家=22/临时=23.
$decide = fn (bool $guest, bool $admin, array $groups, ?int $tag, array $tags): ?string =>
    PollGuardDecision::decide($guest, $admin, $groups, $tag, $tags, [5, 20], [21, 22, 23]);

check('guest untouched', $decide(true, false, [], 2, [2]), null);
check('admin untouched (gate bypass)', $decide(false, true, [], 2, [2]), null);
check('non-committee discussion untouched', $decide(false, false, [3], 2, [6]), null);
check('unresolved committee tag untouched', $decide(false, false, [3], null, [2]), null);
check('resident allowed', $decide(false, false, [3, 5], 2, [2]), 'allow');
check('committee member allowed', $decide(false, false, [3, 20], 2, [2]), 'allow');
check('property denied', $decide(false, false, [3, 21], 2, [2]), 'deny');
check('merchant denied', $decide(false, false, [3, 22], 2, [2]), 'deny');
check('temp guest denied', $decide(false, false, [3, 23], 2, [2]), 'deny');
check('deny wins over allowed (resident + property)', $decide(false, false, [3, 5, 21], 2, [2]), 'deny');
check('deny wins over allowed (committee + merchant)', $decide(false, false, [3, 20, 22], 2, [2]), 'deny');
check('plain member denied in committee poll', $decide(false, false, [3], 2, [2]), 'deny');
check('no groups denied in committee poll', $decide(false, false, [], 2, [2]), 'deny');
check('string ids from DB are normalised', PollGuardDecision::decide(false, false, ['5'], '2' === '2' ? 2 : null, ['2'], ['5'], []), 'allow');

if ($failures > 0) {
    fwrite(STDERR, "$failures failure(s)\n");
    exit(1);
}

echo "All poll-guard decision tests passed.\n";
