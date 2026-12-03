{{-- documentation-scrollspy.view --}}
<script>
(function () {
    var links = [].slice.call(document.querySelectorAll('[data-toc]'));
    if (!links.length || !('IntersectionObserver' in window)) return;
    // Lien actif : bordure orange + fond menthe clair (forme et position, pas la couleur seule), et aria-current.
    var on = ['border-[#ff7a1a]', 'bg-[#e4f3eb]', 'dark:bg-[#0c1c1a]'];
    var off = ['border-transparent'];
    var map = {};
    links.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
    function set(id) {
        links.forEach(function (a) {
            var active = a === map[id];
            on.forEach(function (c) { a.classList.toggle(c, active); });
            off.forEach(function (c) { a.classList.toggle(c, !active); });
            if (active) { a.setAttribute('aria-current', 'location'); } else { a.removeAttribute('aria-current'); }
        });
    }
    set(links[0].getAttribute('href').slice(1));
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) set(e.target.id); });
    }, { rootMargin: '-20% 0px -70% 0px' });
    Object.keys(map).forEach(function (id) {
        var el = document.getElementById(id);
        if (el) io.observe(el);
    });
})();
</script>