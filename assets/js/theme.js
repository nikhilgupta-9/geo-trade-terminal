// Sets the saved light/dark theme before paint and wires any #theme-toggle.
// The same 'gtt-theme' key is used by the calculator at /app/.
(function () {
    var t = localStorage.getItem('gtt-theme');
    if (t !== 'light' && t !== 'dark') t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    document.documentElement.dataset.theme = t;
    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('theme-toggle');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.theme = next;
            localStorage.setItem('gtt-theme', next);
        });
    });
})();
