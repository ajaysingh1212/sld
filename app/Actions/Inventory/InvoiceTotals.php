<?php

namespace App\Actions\Inventory;

use Illuminate\Validation\ValidationException;

final class InvoiceTotals
{
    public static function paise(string|int|float|null $value): int
    {
        return (int) round((float) ($value ?? 0) * 100);
    }

    /** @param list<array<string, mixed>> $lines
     * @return array{lines: list<array<string, int>>, taxable_paise: int, tax_paise: int, cash_paise: int, discount_paise: int, overall_discount_paise: int, total_paise: int}
     */
    public function calculate(array $lines, int $overall): array
    {
        $result = [];
        $weight = 0;
        foreach ($lines as $index => $line) {
            $quantity = (int) $line['quantity'];
            $base = (int) round(self::paise($line['gst_price']) * $quantity / 1.18);
            $cash = self::paise($line['cash_price']) * $quantity;
            $subtotal = $base + $cash;
            $discount = ($line['discount_mode'] ?? 'percent') === 'percent' ? (int) round($subtotal * (float) ($line['discount_value'] ?? 0) / 100) : self::paise($line['discount_value'] ?? 0);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['lines.'.$index.'.discount_value' => 'Line discount cannot exceed its pre-tax value.']);
            }
            $net = $subtotal - $discount;
            $weight += $net;
            $result[] = ['gross' => self::paise($line['gst_price']) * $quantity, 'base' => $base, 'cash' => $cash, 'subtotal' => $subtotal, 'discount' => $discount, 'net' => $net, 'tax_basis_points' => self::paise($line['tax_rate'] ?? 18)];
        }
        if ($overall > $weight) {
            throw ValidationException::withMessages(['overall_discount' => 'Overall discount cannot exceed the pre-tax invoice value.']);
        }
        $remaining = $overall;
        $remainingWeight = $weight;
        $totals = ['taxable_paise' => 0, 'tax_paise' => 0, 'cash_paise' => 0, 'discount_paise' => 0, 'overall_discount_paise' => $overall, 'total_paise' => 0];
        foreach ($result as &$row) {
            $share = $remainingWeight > 0 ? (int) round($remaining * ($row['net'] / $remainingWeight)) : 0;
            $remaining -= $share;
            $remainingWeight -= $row['net'];
            $discount = $row['discount'] + $share;
            $baseDiscount = $row['subtotal'] > 0 ? (int) round($discount * ($row['base'] / $row['subtotal'])) : 0;
            $tax = $discount === 0 && $row['tax_basis_points'] === 1800 ? $row['gross'] - $row['base'] : (int) round(($row['base'] - $baseDiscount) * $row['tax_basis_points'] / 10000);
            $row = ['taxable_paise' => $row['base'] - $baseDiscount, 'cash_paise' => $row['cash'] - ($discount - $baseDiscount), 'discount_paise' => $discount, 'tax_basis_points' => $row['tax_basis_points'], 'tax_paise' => $tax];
            $row['total_paise'] = $row['taxable_paise'] + $row['tax_paise'] + $row['cash_paise'];
            foreach (['taxable_paise', 'cash_paise', 'discount_paise', 'tax_paise', 'total_paise'] as $key) {
                $totals[$key] += $row[$key];
            }
        }
        unset($row);

        return ['lines' => $result] + $totals;
    }
}
