@if (! $forPdf)
<script nonce="{{ Vite::cspNonce() }}">
    // Shrink the A4 sheet to fit narrow windows / the preview frame (screen only, not print).
    (function () {
        function fit() {
            var sheet = document.querySelector('.sheet'); if (!sheet) return;
            var scale = Math.min(1, (window.innerWidth - 16) / sheet.offsetWidth);
            document.body.style.zoom = scale < 1 ? scale : '';
        }
        window.addEventListener('resize', fit); window.addEventListener('load', fit);
        window.addEventListener('beforeprint', function () { document.body.style.zoom = ''; });
        window.addEventListener('afterprint', fit);
    })();
</script>
@endif
