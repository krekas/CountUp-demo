<?php

use App\View\Components\Ean13Barcode;

function barcode(?string $code): Ean13Barcode
{
    return new Ean13Barcode($code);
}

it('computes the check digit of a known barcode', function (string $twelve, int $expected) {
    expect(barcode(null)->checkDigit($twelve))->toBe($expected);
})->with([
    // The canonical EAN-13 worked example.
    'the textbook example' => ['400638133393', 1],
    // A real Australian product prefix (93).
    'an australian prefix' => ['931234567890', 7],
    'all zeroes needs no check' => ['000000000000', 0],
]);

it('accepts a barcode whose check digit is right', function () {
    expect(barcode('4006381333931')->isValid())->toBeTrue()
        ->and(barcode('9312345678907')->isValid())->toBeTrue();
});

it('rejects a barcode whose check digit is wrong', function () {
    // One digit out: exactly the mistype the check digit exists to catch.
    expect(barcode('4006381333932')->isValid())->toBeFalse();
});

it('rejects anything that is not thirteen digits', function (?string $code) {
    expect(barcode($code)->isValid())->toBeFalse()
        ->and(barcode($code)->modules())->toBeNull();
})->with([
    'nothing at all' => [null],
    'empty' => [''],
    'a SKU' => ['ONG-PAN-750'],
    'too short' => ['931234567890'],
    'too long' => ['93123456789078'],
    'letters among the digits' => ['93123456789O7'],
]);

it('draws a symbol of exactly ninety-five modules', function () {
    expect(strlen(barcode('4006381333931')->modules()))->toBe(95);
});

it('draws the guard patterns in the right places', function () {
    $modules = barcode('4006381333931')->modules();

    expect(substr($modules, 0, 3))->toBe('101')          // start guard
        ->and(substr($modules, 45, 5))->toBe('01010')    // centre guard
        ->and(substr($modules, 92, 3))->toBe('101');     // end guard
});

it('encodes the textbook barcode exactly as the standard says', function () {
    // 4006381333931, module for module. The leading 4 is not drawn: it chooses the parity
    // pattern LGLLGG for the six left-hand digits (0 0 6 3 8 1). The right-hand digits
    // (3 3 3 9 3 1) always use the R codes.
    //
    // If this ever changes, every label printed since is suspect, so it is pinned rather
    // than merely described.
    expect(barcode('4006381333931')->modules())->toBe(
        '101'.                  // start guard
        '0001101'.              // 0, L
        '0100111'.              // 0, G
        '0101111'.              // 6, L
        '0111101'.              // 3, L
        '0001001'.              // 8, G
        '0110011'.              // 1, G
        '01010'.                // centre guard
        '1000010'.              // 3, R
        '1000010'.              // 3, R
        '1000010'.              // 3, R
        '1110100'.              // 9, R
        '1000010'.              // 3, R
        '1100110'.              // 1, R (the check digit)
        '101'                   // end guard
    );
});

it('carries the first digit in the parity of the left-hand half, never as bars', function () {
    // Two barcodes differing only in the leading digit must still produce different symbols,
    // because the leading digit is never drawn: it lives in the parity of the left-hand half.
    // If they came out alike, a scanner would read the same product for both.
    $four = barcode('4006381333931')->modules();
    $nine = barcode('9006381333936')->modules();

    expect($four)->not->toBe($nine)
        // The left-hand half differs only in its parity, which is the whole mechanism.
        ->and(substr($four, 3, 42))->not->toBe(substr($nine, 3, 42))
        // Their right-hand digits are the same (3 3 3 9 3) up to the check digit, which the
        // leading digit necessarily changes.
        ->and(substr($four, 50, 35))->toBe(substr($nine, 50, 35));
});
