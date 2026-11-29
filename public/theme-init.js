/* Applique le thème mémorisé avant le premier rendu (pas de flash).
   Fichier externe et synchrone : compatible avec une politique CSP sans 'unsafe-inline'. */
(function () {
    try {
        var t = localStorage.getItem('theme');
        if (t === 'light' || t === 'dark') {
            document.documentElement.dataset.theme = t;
            var c = t === 'dark' ? '#15130f' : '#f4efe4';
            document.querySelectorAll('meta[name="theme-color"]').forEach(function (m) {
                m.setAttribute('content', c);
                m.removeAttribute('media');
            });
        }
    } catch (e) {
        // Stockage indisponible : on suit le thème du système.
    }
})();
