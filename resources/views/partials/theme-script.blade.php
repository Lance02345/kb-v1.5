{{-- In <head> before the page is drawn, so a light page never flashes dark. ?theme=light in a link also works. --}}
<link href="{{ asset('css/theme-light.css') }}?v={{ @filemtime(public_path('css/theme-light.css')) }}" rel="stylesheet">
<script>
    (function () {
        var root = document.documentElement;

        function apply(theme) {
            root.classList.toggle('light', theme === 'light');
            root.classList.toggle('dark', theme !== 'light');
            document.querySelector('meta[name="theme-color"]').content = theme === 'light' ? '#ffffff' : '#0b1020';
        }

        function saved() {
            try { return localStorage.getItem('theme'); } catch (e) { return null; }
        }

        function save(theme) {
            try { localStorage.setItem('theme', theme); } catch (e) {}
        }

        var asked = new URLSearchParams(location.search).get('theme');
        if (asked === 'light' || asked === 'dark') save(asked);
        apply(asked === 'light' || asked === 'dark' ? asked : saved());

        document.addEventListener('click', function (event) {
            if (!event.target.closest('[data-theme-switch]')) return;
            var next = root.classList.contains('light') ? 'dark' : 'light';
            save(next);
            apply(next);
        });
    })();
</script>
