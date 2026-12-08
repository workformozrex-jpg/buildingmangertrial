<?php

namespace App\Support;

class Money
{
    /** 125000.5 → "₹1,25,000.50" (Indian digit grouping). */
    public static function inr(float|string|null $amount, bool $symbol = true): string
    {
        $amount = (float) $amount;
        $neg = $amount < 0;
        [$int, $dec] = explode('.', number_format(abs($amount), 2, '.', ''));
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        if ($rest !== '' && $rest !== false) {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest . ',' . $last3;
        }

        return ($neg ? '-' : '') . ($symbol ? '₹' : '') . $int . '.' . $dec;
    }

    /** 125000 → "One Lakh Twenty Five Thousand Rupees Only". */
    public static function words(float $amount): string
    {
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        $text = $rupees === 0 ? 'Zero' : self::toWords($rupees);
        $out = $text . ' Rupees';
        if ($paise > 0) {
            $out .= ' and ' . self::toWords($paise) . ' Paise';
        }

        return $out . ' Only';
    }

    /** 601800 → "INR Six Lakh One Thousand Eight Hundred Only" (as on the company's invoices). */
    public static function inrWords(float $amount): string
    {
        $rupees = (int) floor(round($amount, 2));
        $paise = (int) round((round($amount, 2) - $rupees) * 100);

        return 'INR '.self::plainWords($rupees).($paise > 0 ? ' and '.self::toWords($paise).' Paise' : '').' Only';
    }

    /** 510000 → "Five Lakh Ten Thousand" (no "Rupees" / "Only"). */
    public static function plainWords(int $n): string
    {
        return $n === 0 ? 'Zero' : self::toWords($n);
    }

    /** 510000 → "5,10,000" (whole rupees, Indian grouping). */
    public static function whole(float|int|string|null $amount): string
    {
        return preg_replace('/\.00$/', '', self::inr((float) round((float) $amount), false));
    }

    /** 1 → "1st", 22 → "22nd". */
    public static function ordinal(int $n): string
    {
        $s = ['th', 'st', 'nd', 'rd'];
        $v = $n % 100;

        return $n.($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]);
    }

    private static function toWords(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $two = function (int $x) use ($ones, $tens): string {
            if ($x < 20) {
                return $ones[$x];
            }

            return trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
        };

        $parts = [];
        foreach ([['Crore', 10000000], ['Lakh', 100000], ['Thousand', 1000], ['Hundred', 100]] as [$name, $size]) {
            if ($n >= $size) {
                $count = intdiv($n, $size);
                $parts[] = ($count >= 100 ? self::toWords($count) : $two($count)) . ' ' . $name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = $two($n);
        }

        return implode(' ', $parts);
    }
}
