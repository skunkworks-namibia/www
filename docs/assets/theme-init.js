/* Apply only an explicit saved theme; otherwise the canonical tokens follow the device. */
(() => {
  try {
    const match = document.cookie.match(/(?:^|;\s*)skunkworks-theme=([^;]+)/);
    const saved = match ? decodeURIComponent(match[1]) : localStorage.getItem('skunkworks-theme');
    if (saved === 'light' || saved === 'dark') document.documentElement.dataset.theme = saved;
  } catch (_) {
    // The system preference remains available when storage is blocked.
  }
})();
