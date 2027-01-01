(function () {
    const STORAGE_KEY = 'peerlearn-theme';
    const root = document.documentElement;

    function applyTheme(isDark) {
        root.classList.toggle('dark-mode', isDark);
        if (document.body) {
            document.body.classList.toggle('dark-mode', isDark);
        }

        const icon = document.getElementById('darkModeIcon');
        const title = document.getElementById('darkModeTitle');
        const sub = document.getElementById('darkModeSub');

        if (icon) icon.textContent = isDark ? '☀️' : '🌙';
        if (title) title.textContent = isDark ? 'Light Mode' : 'Dark Mode';
        if (sub) sub.textContent = isDark ? 'Switch to light theme' : 'Switch to dark theme';
    }

    // Apply immediately on page load
    const savedDark = localStorage.getItem(STORAGE_KEY) === 'dark';
    applyTheme(savedDark);

    // Ensure body class and button text are synced again after DOM finishes loading
    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(localStorage.getItem(STORAGE_KEY) === 'dark');
    });

    // Bind sidebar button click event
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('#darkModeToggle');
        if (!btn) return;
        const isDark = !root.classList.contains('dark-mode');
        localStorage.setItem(STORAGE_KEY, isDark ? 'dark' : 'light');
        applyTheme(isDark);
    });
})();