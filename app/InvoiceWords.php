<?php

namespace App;

final class InvoiceWords
{
    public static function amount(int $paise): string
    {
        $rupees = intdiv($paise, 100);
        $fraction = $paise % 100;

        return ucwords(self::integer($rupees)).' Rupees'.($fraction ? ' And '.ucwords(self::integer($fraction)).' Paise' : '').' Only';
    }

    private static function integer(int $number): string
    {
        $small = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        if ($number < 20) {
            return $small[$number];
        }
        if ($number < 100) {
            $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

            return $tens[intdiv($number, 10)].($number % 10 ? ' '.self::integer($number % 10) : '');
        }
        foreach ([10000000 => 'crore', 100000 => 'lakh', 1000 => 'thousand', 100 => 'hundred'] as $value => $label) {
            if ($number >= $value) {
                return self::integer(intdiv($number, $value)).' '.$label.($number % $value ? ' '.self::integer($number % $value) : '');
            }
        }

        return '';
    }
}
