@font-face { font-family: 'NotoSans'; font-style: normal; font-weight: normal; src: url("{{ $fontBase }}/NotoSans-Regular.ttf") format("truetype"); }
@font-face { font-family: 'NotoSans'; font-style: normal; font-weight: bold; src: url("{{ $fontBase }}/NotoSans-Bold.ttf") format("truetype"); }
@font-face { font-family: 'NotoSans'; font-style: italic; font-weight: normal; src: url("{{ $fontBase }}/NotoSans-Italic.ttf") format("truetype"); }
@font-face { font-family: 'NotoSans'; font-style: italic; font-weight: bold; src: url("{{ $fontBase }}/NotoSans-BoldItalic.ttf") format("truetype"); }
@page { size: A4; margin: {{ $forPdf ? '30pt 0 '.($footerSpace ?? 60).'pt 0' : '0' }}; }
* { box-sizing: border-box; }
body { margin: 0; padding: 0; }
body { font-family: 'NotoSans', 'DejaVu Sans', sans-serif; color: #222; line-height: 1.35; background: {{ $forPdf ? '#fff' : '#e9ecef' }}; }
.sheet { background: #fff; position: relative; }
@if (! $forPdf)
.sheet { width: 595pt; min-height: 842pt; margin: 20px auto; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
@media print {
    html, body { background: #fff; zoom: 1 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .sheet { width: 210mm; min-height: 296.5mm; margin: 0 auto; box-shadow: none; }
}
@endif
table { border-collapse: collapse; }
p { margin: 0; }
