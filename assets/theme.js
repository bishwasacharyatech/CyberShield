// Apply saved theme before the page draws (no flash of wrong theme)
if (localStorage.getItem('theme') === 'light') {
    document.documentElement.setAttribute('data-theme', 'light');
}

document.addEventListener('DOMContentLoaded', function () {
    var sw = document.getElementById('themeSwitch');
    if (!sw) return;
    sw.checked = localStorage.getItem('theme') === 'light';
    sw.addEventListener('change', function () {
        if (sw.checked) {
            localStorage.setItem('theme', 'light');
            document.documentElement.setAttribute('data-theme', 'light');
        } else {
            localStorage.setItem('theme', 'dark');
            document.documentElement.removeAttribute('data-theme');
        }
    });
});