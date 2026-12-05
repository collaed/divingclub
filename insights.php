<?php

declare(strict_types=1);

/**
 * PHP Insights baseline — intentionally loose.
 *
 * Added 2026-12-05 to get a first real signal without drowning it in noise
 * from rules that fight this project's own established conventions (Pint's
 * own preset is 'laravel' too — see pint.json). Start here, then tighten:
 * once the genuinely actionable findings (empty catches, suppressed errors,
 * assignment-in-condition, dead code) are cleared, remove items from
 * 'remove'/'exclude' below one at a time and re-baseline, rather than
 * re-adding everything at once.
 */

use NunoMaduro\PhpInsights\Domain\Insights\ClassMethodAverageCyclomaticComplexityIsHigh;
use NunoMaduro\PhpInsights\Domain\Insights\CyclomaticComplexityIsHigh;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenDefineFunctions;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenFinalClasses;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenNormalClasses;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenPrivateMethods;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenTraits;
use NunoMaduro\PhpInsights\Domain\Insights\MethodCyclomaticComplexityIsHigh;
use PHP_CodeSniffer\Standards\Generic\Sniffs\Files\LineLengthSniff;
use PHP_CodeSniffer\Standards\Generic\Sniffs\PHP\DisallowShortOpenTagSniff;
use PhpCsFixer\Fixer\FunctionNotation\StaticLambdaFixer;
use SlevomatCodingStandard\Sniffs\Classes\ClassStructureSniff;
use SlevomatCodingStandard\Sniffs\Classes\ForbiddenPublicPropertySniff;
use SlevomatCodingStandard\Sniffs\Commenting\UselessFunctionDocCommentSniff;
use SlevomatCodingStandard\Sniffs\ControlStructures\DisallowShortTernaryOperatorSniff;
use SlevomatCodingStandard\Sniffs\Functions\FunctionLengthSniff;
use SlevomatCodingStandard\Sniffs\Namespaces\AlphabeticallySortedUsesSniff;
use SlevomatCodingStandard\Sniffs\PHP\ShortListSniff;
use SlevomatCodingStandard\Sniffs\TypeHints\DisallowArrayTypeHintSyntaxSniff;
use SlevomatCodingStandard\Sniffs\TypeHints\DisallowMixedTypeHintSniff;
use SlevomatCodingStandard\Sniffs\TypeHints\ParameterTypeHintSniff;
use SlevomatCodingStandard\Sniffs\TypeHints\PropertyTypeHintSniff;
use SlevomatCodingStandard\Sniffs\TypeHints\ReturnTypeHintSniff;

return [

    'preset' => 'laravel',

    'ide' => null,

    'exclude' => [
        'bootstrap/cache',
        'storage',
        'public/build',
        'database/migrations',
    ],

    'add' => [
        // Laravel preset's only addition (final-by-default) — see 'remove'
        // below for why it's switched back off for this loose baseline.
    ],

    'remove' => [
        // --- Already removed by the 'laravel' preset, kept explicit here so
        // the intent survives a future preset change ---
        AlphabeticallySortedUsesSniff::class,
        DisallowMixedTypeHintSniff::class,
        ForbiddenDefineFunctions::class,
        ForbiddenNormalClasses::class,
        ForbiddenTraits::class,
        UselessFunctionDocCommentSniff::class,

        // --- This project's own, deliberate style choices (match pint.json's
        // own 'laravel' preset — these aren't gaps, they're decisions) ---
        ForbiddenFinalClasses::class,              // nothing here is final; not a house convention
        ForbiddenPublicPropertySniff::class,        // DTOs/events use public properties throughout
        DisallowShortTernaryOperatorSniff::class,   // `?:` is used deliberately and often
        DisallowArrayTypeHintSyntaxSniff::class,    // "string[]" docblocks are the house style
        LineLengthSniff::class,                     // Pint's own preset has no line-length rule
        StaticLambdaFixer::class,                   // noisiest single rule in the default run (485 hits) — revisit once everything else is clean
        ShortListSniff::class,                      // [$a, $b] destructuring is fine
        DisallowShortOpenTagSniff::class,            // not applicable to this codebase (no short tags used anyway); avoids a noisy false trail
        ParameterTypeHintSniff::class,               // 38 hits; PHPStan level 6 already covers real type-safety gaps more precisely
        PropertyTypeHintSniff::class,                 // 157 hits, same reasoning
        ReturnTypeHintSniff::class,                   // 338 hits, same reasoning — single biggest noise source in the first baseline
        ClassStructureSniff::class,                   // 102 hits ("members must be in X order") — no house convention for this, not worth the churn yet
    ],

    'config' => [
        ForbiddenPrivateMethods::class => [
            'title' => 'The usage of private methods is not idiomatic in Laravel.',
        ],

        // Loosened thresholds (defaults: 5, 5, 5.0, 20 lines) — real findings
        // under the defaults were mostly pre-existing, unremarkable Laravel
        // controller/service methods, not actual complexity problems. These
        // numbers are a starting point to tighten back down later, not a
        // considered final value.
        CyclomaticComplexityIsHigh::class => ['maxComplexity' => 10],
        MethodCyclomaticComplexityIsHigh::class => ['maxMethodComplexity' => 10],
        ClassMethodAverageCyclomaticComplexityIsHigh::class => ['maxClassMethodAverageComplexity' => 8.0],
        FunctionLengthSniff::class => ['maxLinesLength' => 60],
    ],

    'requirements' => [
        // No enforced minimums yet — this is a baseline, not a gate. Once the
        // genuinely actionable categories above are addressed, consider
        // setting min-complexity/min-code here and wiring `phpinsights` into
        // CI as a non-blocking report (not a merge gate) before ever making
        // it one.
    ],

    'threads' => null,

    'timeout' => 120,
];
