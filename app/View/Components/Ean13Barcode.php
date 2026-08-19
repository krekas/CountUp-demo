<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Draws a real, scannable EAN-13 barcode as inline SVG.
 *
 * EAN-13 is what is printed on the side of a carton of chlorine tablets, and it is what the
 * seeded and imported product barcodes are. The symbology is small enough to render honestly
 * rather than pull in a dependency, and rendering it honestly matters: a barcode that merely
 * looks like a barcode is worse than none, because a scanner will refuse it and somebody will
 * spend ten minutes working out why.
 *
 * The encoding, in full:
 *
 * - 95 modules: a 3-module start guard, six left digits of 7 modules each, a 5-module centre
 *   guard, six right digits of 7 modules each, and a 3-module end guard.
 * - The *first* of the thirteen digits is never drawn. It is carried in the choice of L or G
 *   parity across the six left-hand digits, which is what lets a scanner read the symbol
 *   upside down and know that it has.
 * - The thirteenth digit is a mod-10 check digit, so a mistyped barcode is caught here.
 *
 * A code that is not a valid EAN-13 renders nothing at all, and the label falls back to
 * printing the SKU as text, which a person can still read out over the phone.
 */
class Ean13Barcode extends Component
{
    /**
     * Left-hand digits, odd parity.
     *
     * @var array<int, string>
     */
    private const L_CODES = [
        '0001101', '0011001', '0010011', '0111101', '0100011',
        '0110001', '0101111', '0111011', '0110111', '0001011',
    ];

    /**
     * Left-hand digits, even parity.
     *
     * @var array<int, string>
     */
    private const G_CODES = [
        '0100111', '0110011', '0011011', '0100001', '0011101',
        '0111001', '0000101', '0010001', '0001001', '0010111',
    ];

    /**
     * Right-hand digits: always the complement of the L codes.
     *
     * @var array<int, string>
     */
    private const R_CODES = [
        '1110010', '1100110', '1101100', '1000010', '1011100',
        '1001110', '1010000', '1000100', '1001000', '1110100',
    ];

    /**
     * How the first digit is carried in the parity of the other six.
     *
     * @var array<int, string>
     */
    private const PARITY = [
        'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG',
        'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL',
    ];

    public function __construct(
        public ?string $barcode = null,
        public int $height = 60,
        public int $moduleWidth = 2,
    ) {}

    public function render(): View|Closure|string
    {
        return view('components.ean13-barcode', [
            'modules' => $this->modules(),
            'digits' => $this->isValid() ? $this->barcode : null,
            'width' => 95 * $this->moduleWidth,
        ]);
    }

    public function isValid(): bool
    {
        $barcode = (string) $this->barcode;

        if (preg_match('/^\d{13}$/', $barcode) !== 1) {
            return false;
        }

        return $this->checkDigit(substr($barcode, 0, 12)) === (int) $barcode[12];
    }

    /**
     * The 95 modules of the symbol, as a string of 1s (bar) and 0s (space).
     */
    public function modules(): ?string
    {
        if (! $this->isValid()) {
            return null;
        }

        $digits = array_map(intval(...), str_split((string) $this->barcode));
        $parity = self::PARITY[$digits[0]];

        $modules = '101';

        foreach (range(1, 6) as $position) {
            $modules .= $parity[$position - 1] === 'L'
                ? self::L_CODES[$digits[$position]]
                : self::G_CODES[$digits[$position]];
        }

        $modules .= '01010';

        foreach (range(7, 12) as $position) {
            $modules .= self::R_CODES[$digits[$position]];
        }

        return $modules.'101';
    }

    /**
     * The EAN-13 check digit: every second digit counts triple, and the check digit is
     * whatever it takes to reach the next multiple of ten.
     */
    public function checkDigit(string $twelveDigits): int
    {
        $sum = 0;

        foreach (str_split($twelveDigits) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }

        return (10 - ($sum % 10)) % 10;
    }
}
