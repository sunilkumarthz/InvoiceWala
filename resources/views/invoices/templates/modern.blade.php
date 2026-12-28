@php
    use App\Support\Money;
    $fmtDesc = fn ($text) => preg_replace('/(\d)(st|nd|rd|th)\b/', '$1<sup>$2</sup>', nl2br(e($text)));
    $rates = $invoice->items->pluck('gst_rate')->unique()->values();
    $rateLabel = fn ($divide = 1) => $rates->count() === 1 ? ' @ '.Money::plain($rates->first() / $divide).'%' : '';
    $showQty = isset($billedClock) || $invoice->is_gst || $invoice->items->contains(fn ($i) => $i->qty != 1);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ pathinfo($invoice->fileName(), PATHINFO_FILENAME) }}</title>
<style>
@include('invoices.templates._fonts')
.sheet { padding: {{ $forPdf ? 32 : 62 }}pt 24pt {{ $forPdf ? 0 : 80 }}pt 24pt; font-size: 8.6pt; }
.title { margin: 0 auto 30pt auto; }
.title td { font-size: 19pt; font-weight: bold; font-style: italic; letter-spacing: -0.2pt; border-bottom: 1.3pt solid #222; line-height: 22pt; padding: 0 1pt 1pt 1pt; text-align: center; }
.head td { vertical-align: top; }
.logo { max-width: 165pt; max-height: 72pt; }
.meta td { font-size: 11pt; padding: 0 0 4pt 0; color: #333; }
.meta td.v { text-align: right; padding-left: 22pt; }
.party { width: 100%; margin-top: 30pt; }
.box { border: 1px solid #bdbdbd; border-radius: 4pt; padding: 13pt 14pt 0 14pt; height: 111pt; vertical-align: top; width: 49%; }
.box h4 { margin: 0 0 3pt 0; font-size: 10.5pt; }
.box .name { font-weight: bold; font-size: 8.4pt; margin-bottom: 1pt; }
.box .addr { font-size: 8.6pt; line-height: 13pt; color: #333; }
.box .kv { margin-top: 7pt; font-size: 8.6pt; color: #333; }
.box .kv b { color: #111; }
.items-head { background: #1c1b22; border-radius: 4pt 4pt 0 0; margin-top: 20pt; }
.items-head table { width: 100%; }
.items-head th { color: #fff; font-size: 8.6pt; text-align: left; padding: 9pt 11pt; }
.items-head th.amt { text-align: right; width: 110pt; }
.items-body { border: 1px solid #c8c8c8; border-top: none; padding: 0 11pt 26pt 11pt; }
.items-body table { width: 100%; }
.items-body td { padding: 10pt 0 6pt 0; border-bottom: 1px solid #d0d0d0; font-size: 8.4pt; vertical-align: top; }
.items-body td.amt { text-align: right; width: 110pt; white-space: nowrap; }
.items-body .sub { color: #666; font-size: 7.4pt; margin-top: 2pt; }
sup { font-size: 60%; line-height: 0; vertical-align: super; }
.bottom { width: 100%; margin-top: 18pt; page-break-inside: avoid; }
.bottom td { vertical-align: top; }
.bank h4 { margin: 0 0 4pt 0; font-size: 10.5pt; }
.bank .lines { font-size: 11pt; line-height: 18.6pt; color: #222; }
.totals { width: 100%; }
.totals td { padding: 2pt 0; font-size: 9pt; }
.totals td.r { text-align: right; }
.totals tr.grand td { font-size: 12.5pt; font-weight: bold; padding: 4pt 0 7pt 0; border-bottom: 1px solid #888; }
.words { margin-top: 15pt; font-size: 9pt; }
.words b { display: block; margin-bottom: 1pt; }
.notes { margin-top: 18pt; font-size: 8.4pt; color: #444; line-height: 12pt; }
.sign { margin-top: 45pt; text-align: right; }
.sign img { max-height: 52pt; max-width: 130pt; margin-right: 22pt; }
.sign .lbl { font-weight: bold; font-size: 9pt; padding-right: 9pt; margin-top: 6pt; }
.footer { left: 0; right: 0; bottom: {{ $forPdf ? '-60pt' : '0' }}; height: 60pt; text-align: center; }
.footer .jur { position: absolute; left: 0; right: 0; bottom: 18pt; font-size: 5.3pt; font-weight: bold; font-style: italic; color: #222; }
.footer .bar { position: absolute; left: 0; right: 0; bottom: 0; height: 6pt; background: #1c1b22; }
</style>
</head>
<body>
@if ($forPdf)
<div class="footer" style="position: fixed;">
    <div class="jur">@if (!empty($seller['jurisdiction']))*{{ $seller['jurisdiction'] }}*@endif</div>
    <div class="bar"></div>
</div>
@endif
<div class="sheet">
    <table class="title"><tr><td>{{ $invoice->title }}</td></tr></table>

    <table class="head" width="100%">
        <tr>
            <td>
                @if ($logo)
                    <img class="logo" src="{{ $logo }}" alt="logo">
                @else
                    <div style="font-size:18pt;font-weight:bold;">{{ $seller['name'] }}</div>
                @endif
            </td>
            <td align="right">
                <table class="meta" style="margin-left:auto;">
                    <tr><td>Invoice No:</td><td class="v">{{ $invoice->number }}</td></tr>
                    <tr><td>Invoice Date:</td><td class="v">{{ $invoice->invoice_date->format('d/m/Y') }}</td></tr>
                    @if ($invoice->due_date)
                        <tr><td>Due Date:</td><td class="v">{{ $invoice->due_date->format('d/m/Y') }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="party">
        <tr>
            <td class="box">
                <h4>Billed by:</h4>
                <div class="name">{{ $seller['name'] }}</div>
                <div class="addr">{!! nl2br(e($seller['address'] ?? '')) !!}</div>
                @if (!empty($seller['gstin']))<div class="kv"><b>GSTIN:</b> {{ $seller['gstin'] }}</div>@endif
                @if (!empty($seller['pan']))<div class="kv" @if(!empty($seller['gstin'])) style="margin-top:1pt" @endif><b>PAN:</b> {{ $seller['pan'] }}</div>@endif
            </td>
            <td style="width:2%"></td>
            <td class="box">
                <h4>Billed to:</h4>
                <div class="name">{{ $buyer['name'] }}</div>
                <div class="addr">{!! nl2br(e($buyer['address'] ?? '')) !!}@if (!empty($buyer['phone'])), &nbsp;Ph: {{ $buyer['phone'] }}@endif</div>
                @php $kvFirst = true; @endphp
                @foreach (['gstin' => 'GSTIN', 'pan' => 'PAN'] as $k => $label)
                    @if (!empty($buyer[$k]))<div class="kv" @if(!$kvFirst) style="margin-top:1pt" @endif><b>{{ $label }}:</b> {{ $buyer[$k] }}</div>@php $kvFirst = false; @endphp@endif
                @endforeach
                @if ($invoice->po_number)<div class="kv" @if(!$kvFirst) style="margin-top:1pt" @endif><b>PO:</b> {{ $invoice->po_number }}</div>@php $kvFirst = false; @endphp@endif
                @if ($invoice->is_gst && $invoice->place_of_supply)<div class="kv" style="margin-top:1pt"><b>Place of Supply:</b> {{ $invoice->place_of_supply }}</div>@endif
            </td>
        </tr>
    </table>

    <div class="items-head">
        <table><tr><th>Item #/Item Description</th><th class="amt">Amount</th></tr></table>
    </div>
    <div class="items-body">
        <table>
            @foreach ($invoice->items as $i => $item)
                <tr>
                    <td>
                        {{ $i + 1 }}. {!! $fmtDesc($item->description) !!}
                        @if ($showQty)
                            <div class="sub">
                                @if ($item->hsn_sac)HSN/SAC: {{ $item->hsn_sac }} &nbsp;&middot;&nbsp; @endif
                                {{ $billedClock ?? Money::plain($item->qty) }}{{ $item->unit ? ' '.$item->unit : '' }} &times; &#8377;{{ Money::short($item->rate) }}
                                @if ($invoice->is_gst) &nbsp;&middot;&nbsp; GST {{ Money::plain($item->gst_rate) }}%@if ($item->cess_rate > 0) + Cess {{ Money::plain($item->cess_rate) }}%@endif @endif
                            </div>
                        @endif
                    </td>
                    <td class="amt">&#8377; <b>{{ Money::plain($item->amount) }}/-</b></td>
                </tr>
            @endforeach
        </table>
    </div>

    <table class="bottom">
        <tr>
            <td style="width:55%; padding-right:20pt;">
                @if ($invoice->bank_details)
                    <div class="bank">
                        <h4>Bank &amp; Payment Details:</h4>
                        <div class="lines">{!! nl2br(e($invoice->bank_details)) !!}</div>
                    </div>
                @endif
                @if ($invoice->notes)
                    <div class="notes"><b>Notes:</b><br>{!! nl2br(e($invoice->notes)) !!}</div>
                @endif
                @if ($invoice->terms)
                    <div class="notes"><b>Terms &amp; Conditions:</b><br>{!! nl2br(e($invoice->terms)) !!}</div>
                @endif
            </td>
            <td style="width:45%;">
                <table class="totals">
                    @if ($invoice->is_gst || $invoice->round_off != 0)
                        <tr><td>Sub Total</td><td class="r">&#8377;{{ Money::short($invoice->subtotal) }}</td></tr>
                        @if ($invoice->tax_type === 'cgst_sgst')
                            <tr><td>CGST{{ $rateLabel(2) }}</td><td class="r">&#8377;{{ Money::short($invoice->cgst_total) }}</td></tr>
                            <tr><td>SGST{{ $rateLabel(2) }}</td><td class="r">&#8377;{{ Money::short($invoice->sgst_total) }}</td></tr>
                        @elseif ($invoice->tax_type === 'igst')
                            <tr><td>IGST{{ $rateLabel() }}</td><td class="r">&#8377;{{ Money::short($invoice->igst_total) }}</td></tr>
                        @endif
                        @if ($invoice->cess_total > 0)
                            <tr><td>Cess</td><td class="r">&#8377;{{ Money::short($invoice->cess_total) }}</td></tr>
                        @endif
                        @if ($invoice->round_off != 0)
                            <tr><td>Round Off</td><td class="r">{{ $invoice->round_off > 0 ? '+' : '' }}{{ number_format($invoice->round_off, 2) }}</td></tr>
                        @endif
                    @endif
                    <tr class="grand"><td>Total</td><td class="r">&#8377;{{ Money::short($invoice->total) }}/-</td></tr>
                </table>
                <div class="words"><b>Total (In words)</b>{{ Money::words($invoice->total) }}</div>

                <div class="sign">
                    @if ($signature)<img src="{{ $signature }}" alt="signature"><br>@else<div style="height:52pt"></div>@endif
                    <div class="lbl">Authorised Signatory</div>
                </div>
            </td>
        </tr>
    </table>
</div>
@if (! $forPdf)
<style>.footer.web { position: absolute; }</style>
<script nonce="{{ Vite::cspNonce() }}">
    // place footer at the bottom of the A4 sheet in browser preview
    document.addEventListener('DOMContentLoaded', function () {
        var f = document.getElementById('webfooter'); document.querySelector('.sheet').appendChild(f); f.style.display = 'block';
    });
</script>
<div id="webfooter" class="footer web" style="display:none;">
    @if (!empty($seller['jurisdiction']))<div class="jur">*{{ $seller['jurisdiction'] }}*</div>@endif
    <div class="bar"></div>
</div>
@endif
@include('invoices.templates._webscale')
</body>
</html>
