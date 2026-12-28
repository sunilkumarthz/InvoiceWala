@php
    use App\Support\Money;
    $gst = $invoice->is_gst;
    $taxCols = match ($invoice->tax_type) {
        'cgst_sgst' => ['cgst' => 'CGST', 'sgst' => 'SGST'],
        'igst' => ['igst' => 'IGST'],
        default => [],
    };
    $rates = $invoice->items->pluck('gst_rate')->unique()->values();
    $rateLabel = fn ($divide = 1) => $rates->count() === 1 ? ' ('.Money::plain($rates->first() / $divide).'%)' : '';
    // column widths are content widths; each cell adds 12pt horizontal padding
    $cols = 5 + ($gst ? 2 : 0) + count($taxCols);
    $descWidth = 505 - 10 - 28 - 44 - 56 - ($gst ? 46 + 36 : 0) - count($taxCols) * 42 - $cols * 12;
    $sellerLines = array_filter(preg_split('/\r?\n/', (string) ($seller['address'] ?? '')));
    $buyerLines = array_filter(preg_split('/\r?\n/', (string) ($buyer['address'] ?? '')));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ pathinfo($invoice->fileName(), PATHINFO_FILENAME) }}</title>
<style>
@include('invoices.templates._fonts')
.sheet { padding: {{ $forPdf ? 22 : 52 }}pt 45pt {{ $forPdf ? 0 : 70 }}pt 45pt; font-size: 9pt; color: #333; }
.top td { vertical-align: top; }
.seller { font-size: 11.4pt; line-height: 17.5pt; color: #333; }
.title { font-size: 26pt; text-align: right; line-height: 1; color: #111; letter-spacing: -0.3pt; }
.inv-no { text-align: right; font-weight: bold; font-size: 8.4pt; margin-top: 8pt; color: #333; }
.billto-lbl { font-size: 8.4pt; margin-top: 28pt; margin-bottom: 3pt; }
.buyer { font-size: 11.4pt; line-height: 17.5pt; color: #111; }
.dates td { font-size: 11.4pt; padding: 3pt 0 0 0; color: #111; }
.dates td.l { color: #555; font-size: 9pt; text-align: right; padding-right: 30pt; }
.dates td.v { text-align: right; }
.pos { font-size: 8.4pt; margin-top: 18pt; }
.items { width: 505pt; margin-top: 14pt; }
.items th { background: #000; color: #fff; font-weight: normal; font-size: 9pt; padding: 7pt 6pt; text-align: center; }
.items th.l { text-align: left; }
.items th.r, .items td.r { text-align: right; }
.items td { padding: 9pt 6pt 8pt 6pt; font-size: 8.8pt; line-height: 12.8pt; vertical-align: top; text-align: center; color: #222; }
.items td.l { text-align: left; }
.items td .rate { color: #888; font-size: 8.4pt; margin-top: 0; }
.items tr.last td { border-bottom: 1.5px solid #000; }
.totals { width: 100%; margin-top: 6pt; }
.totals td { padding: 7pt 6pt; font-size: 9pt; text-align: right; }
.totals td.lbl { width: 78%; }
.totals tr.grand td { font-weight: bold; padding-top: 14pt; color: #111; }
.words { text-align: right; font-size: 8.4pt; color: #555; padding: 0 6pt; }
.section { margin-top: 40pt; }
.section h4 { font-weight: normal; font-size: 9.6pt; margin: 0 0 6pt 0; color: #333; }
.section .txt { font-size: 7.8pt; line-height: 12.2pt; color: #333; }
.gap { margin-top: 12pt; }
.sign { text-align: right; margin-top: 30pt; }
.sign img { max-height: 50pt; max-width: 130pt; }
.sign .lbl { font-weight: bold; font-size: 9pt; margin-top: 4pt; }
.footer { left: 45pt; right: 45pt; bottom: {{ $forPdf ? '-36pt' : '24pt' }}; height: 12pt; text-align: center; border-top: 1.5px solid #000; padding-top: 10pt; font-size: 8pt; color: #555; }
</style>
</head>
<body>
@if ($forPdf)
<div class="footer" style="position: fixed;">{{ $seller['jurisdiction'] ?? '' }}</div>
@endif
<div class="sheet">
    <table class="top" width="100%">
        <tr>
            <td style="width:55%; padding-top:12pt;">
                <div class="seller">
                    {{ $seller['name'] }}<br>
                    @foreach ($sellerLines as $line){{ $line }}<br>@endforeach
                    @if (!empty($seller['gstin']))GSTIN {{ $seller['gstin'] }}<br>@endif
                    @if (!empty($seller['pan']) && empty($seller['gstin']))<span style="font-size:9pt">PAN {{ $seller['pan'] }}</span>@endif
                </div>
            </td>
            <td style="width:45%;">
                <div class="title">{{ $invoice->title }}</div>
                <div class="inv-no">Invoice# {{ $invoice->number }}</div>
            </td>
        </tr>
    </table>

    <table width="100%">
        <tr>
            <td style="width:60%; vertical-align: bottom;">
                <div class="billto-lbl">Bill To:</div>
                <div class="buyer">
                    {{ $buyer['name'] }}<br>
                    @foreach ($buyerLines as $line){{ $line }}<br>@endforeach
                    @if (!empty($buyer['gstin']))GSTIN {{ $buyer['gstin'] }}@endif
                </div>
            </td>
            <td style="width:40%; vertical-align: bottom;">
                <table class="dates" style="margin-left:auto;">
                    <tr><td class="l">Invoice Date :</td><td class="v">{{ $invoice->invoice_date->format('M d, Y') }}</td></tr>
                    @if ($invoice->due_date)<tr><td class="l">Due Date :</td><td class="v">{{ $invoice->due_date->format('M d, Y') }}</td></tr>@endif
                    @if ($invoice->po_number)<tr><td class="l">P.O.# :</td><td class="v">{{ $invoice->po_number }}</td></tr>@endif
                </table>
            </td>
        </tr>
    </table>

    @if ($gst && $invoice->place_of_supply)
        <div class="pos">Place of Supply: {{ $invoice->place_of_supply }}</div>
    @endif

    <table class="items">
        <tr>
            <th style="width:10pt;">#</th>
            <th class="l" style="width:{{ $descWidth }}pt;">Item Description</th>
            @if ($gst)<th style="width:46pt;">HSN/SAC</th>@endif
            <th style="width:28pt;">Qty</th>
            <th style="width:44pt;">Rate</th>
            @foreach ($taxCols as $label)<th style="width:42pt;">{{ $label }}</th>@endforeach
            @if ($gst)<th style="width:36pt;">Cess</th>@endif
            <th class="r" style="width:56pt;">Amount</th>
        </tr>
        @foreach ($invoice->items as $i => $item)
            <tr class="{{ $loop->last ? 'last' : '' }}">
                <td>{{ $i + 1 }}</td>
                <td class="l">{!! nl2br(e($item->description)) !!}</td>
                @if ($gst)<td>{{ $item->hsn_sac }}</td>@endif
                <td>{{ $billedClock ?? Money::plain($item->qty) }}@if ($item->unit)<div class="rate">{{ $item->unit }}</div>@endif</td>
                <td>{{ Money::plain($item->rate) }}</td>
                @foreach ($taxCols as $key => $label)
                    <td>{{ number_format($item->$key, 2, '.', '') }}<div class="rate">{{ Money::plain($key === 'igst' ? $item->gst_rate : $item->gst_rate / 2) }}%</div></td>
                @endforeach
                @if ($gst)<td>{{ number_format($item->cess, 2, '.', '') }}<div class="rate">{{ Money::plain($item->cess_rate) }}%</div></td>@endif
                <td class="r">{{ number_format($item->amount, 2, '.', '') }}</td>
            </tr>
        @endforeach
    </table>

    <div style="page-break-inside: avoid;">
    <table class="totals">
        <tr><td class="lbl">Sub Total</td><td>{{ number_format($invoice->subtotal, 2, '.', '') }}</td></tr>
        @if ($invoice->cgst_total > 0)<tr><td class="lbl">CGST{{ $rateLabel(2) }}</td><td>{{ number_format($invoice->cgst_total, 2, '.', '') }}</td></tr>@endif
        @if ($invoice->sgst_total > 0)<tr><td class="lbl">SGST{{ $rateLabel(2) }}</td><td>{{ number_format($invoice->sgst_total, 2, '.', '') }}</td></tr>@endif
        @if ($invoice->igst_total > 0)<tr><td class="lbl">IGST{{ $rateLabel() }}</td><td>{{ number_format($invoice->igst_total, 2, '.', '') }}</td></tr>@endif
        @if ($invoice->cess_total > 0)<tr><td class="lbl">Cess</td><td>{{ number_format($invoice->cess_total, 2, '.', '') }}</td></tr>@endif
        @if ($invoice->round_off != 0)<tr><td class="lbl">Rounding</td><td>{{ number_format($invoice->round_off, 2, '.', '') }}</td></tr>@endif
        <tr class="grand"><td class="lbl">TOTAL</td><td>Rs.{{ Money::inr($invoice->total) }}</td></tr>
    </table>
    @if ($invoice->taxTotal() > 0)
        <div class="words">Total in words: {{ Money::words($invoice->total) }}</div>
    @endif
    </div>

    @if ($invoice->notes || $invoice->bank_details)
        <div class="section">
            <h4>Notes</h4>
            @if ($invoice->notes)<div class="txt">{!! nl2br(e($invoice->notes)) !!}</div>@endif
            @if ($invoice->bank_details)<div class="txt gap">{!! nl2br(e($invoice->bank_details)) !!}</div>@endif
        </div>
    @endif

    @if ($invoice->terms)
        <div class="section" style="margin-top:28pt;">
            <h4>Terms &amp; Conditions</h4>
            <div class="txt">{!! nl2br(e($invoice->terms)) !!}</div>
        </div>
    @endif

    @if ($signature)
        <div class="sign"><img src="{{ $signature }}" alt="signature"><div class="lbl">Authorised Signatory</div></div>
    @endif

    @if (! $forPdf)
        <div class="footer" style="position:absolute;">{{ $seller['jurisdiction'] ?? '' }}</div>
    @endif
</div>
@include('invoices.templates._webscale')
</body>
</html>
