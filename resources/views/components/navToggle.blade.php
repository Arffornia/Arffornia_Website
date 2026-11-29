{{-- Menu button for narrow screens; layout.css hides it where the links fit on one line. --}}
<button type="button" class="nav-toggle" data-nav-toggle aria-controls="site-nav" aria-expanded="false" aria-label="{{ __('nav.menu') }}">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
</button>
<script>
    (function () {
        var button = document.currentScript.previousElementSibling;
        var header = button.closest('[data-site-header]');
        button.addEventListener('click', function () {
            var open = header.toggleAttribute('data-nav-open');
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    })();
</script>
