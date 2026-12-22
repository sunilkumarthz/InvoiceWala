<?php

namespace App\Support;

class InvoiceCalculator
{
    /**
     * Calculates line items and totals.
     * Intra-state supply (seller state == place of supply) => CGST + SGST (half each), otherwise IGST.
     *
     * @return array{items: array, totals: array}
     */
    public static function calculate(array $rows, bool $isGst, ?string $sellerState, ?string $placeOfSupply, bool $roundOff = false): array
    {
        $taxType = 'none';
        if ($isGst) {
            $intra = $sellerState && $placeOfSupply && strcasecmp(trim($sellerState), trim($placeOfSupply)) === 0;
            $taxType = $intra ? 'cgst_sgst' : 'igst';
        }

        $items = [];
        $t = ['subtotal' => 0, 'cgst_total' => 0, 'sgst_total' => 0, 'igst_total' => 0, 'cess_total' => 0];

        foreach (array_values($rows) as $i => $row) {
            // Quantities, rates and tax rates are stored with two decimals: calculate with the stored values.
            $qty = round((float) ($row['qty'] ?? 1), 2);
            $rate = round((float) ($row['rate'] ?? 0), 2);
            $amount = round($qty * $rate, 2);
            $gstRate = $isGst ? round((float) ($row['gst_rate'] ?? 0), 2) : 0;
            $cessRate = $isGst ? round((float) ($row['cess_rate'] ?? 0), 2) : 0;

            $tax = round($amount * $gstRate / 100, 2);
            $cgst = $sgst = $igst = 0;
            if ($taxType === 'cgst_sgst') {
                $cgst = round($tax / 2, 2);
                $sgst = round($tax - $cgst, 2);
            } elseif ($taxType === 'igst') {
                $igst = $tax;
            }
            $cess = round($amount * $cessRate / 100, 2);

            $items[] = [
                'sort' => $i,
                'description' => trim((string) ($row['description'] ?? '')),
                'hsn_sac' => $row['hsn_sac'] ?? null,
                'qty' => $qty,
                'unit' => $row['unit'] ?? null,
                'rate' => $rate,
                'amount' => $amount,
                'gst_rate' => $gstRate,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => $igst,
                'cess_rate' => $cessRate,
                'cess' => $cess,
                'total' => round($amount + $cgst + $sgst + $igst + $cess, 2),
            ];

            $t['subtotal'] += $amount;
            $t['cgst_total'] += $cgst;
            $t['sgst_total'] += $sgst;
            $t['igst_total'] += $igst;
            $t['cess_total'] += $cess;
        }

        $t = array_map(fn ($v) => round($v, 2), $t);
        $gross = round(array_sum($t), 2);
        $t['round_off'] = $roundOff ? round(round($gross) - $gross, 2) : 0;
        $t['total'] = round($gross + $t['round_off'], 2);
        $t['tax_type'] = $taxType;

        return ['items' => $items, 'totals' => $t];
    }
}
