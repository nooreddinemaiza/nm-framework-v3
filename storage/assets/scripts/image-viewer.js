/**
 * Image viewer (Alpine.js)
 *
 * Any <img> that is NOT inside an <a> becomes clickable and opens in a lightbox.
 * - Works for images added later (x-for, fetch, etc.) thanks to event delegation.
 * - Opt out: add data-no-zoom on an <img> or on any parent to disable a whole area.
 * - Bigger version: add data-full-src="/path/to/large.jpg" on the <img>.
 *
 * Load this file BEFORE Alpine starts, and include image-viewer.php once in your layout.
 */
document.addEventListener('alpine:init', () => {
    Alpine.store('imageViewer', {
        open: false,
        src: '',
        alt: '',
        loaded: false,

        init() {
            // Zoom cursor on every eligible image (also covers dynamically added ones).
            const style = document.createElement('style');
            style.textContent =
                'img:not(a img):not([data-no-zoom]):not([data-no-zoom] img):not([data-image-viewer] img){cursor:zoom-in}';
            document.head.appendChild(style);

            // One delegated listener for the whole page.
            document.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.button !== 0) return;
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

                const img = event.target instanceof Element ? event.target.closest('img') : null;
                if (!img || !this.isZoomable(img)) return;

                event.preventDefault();
                this.show(img);
            });

            // Escape closes the viewer first, without also closing a modal underneath.
            window.addEventListener(
                'keydown',
                (event) => {
                    if (event.key === 'Escape' && this.open) {
                        event.stopPropagation();
                        this.close();
                    }
                },
                true
            );
        },

        isZoomable(img) {
            return !img.closest('a, [data-no-zoom], [data-image-viewer]');
        },

        show(img) {
            const src = img.dataset.fullSrc || img.currentSrc || img.src;
            if (!src) return;

            this.loaded = false;
            this.src = src;
            this.alt = img.alt || '';
            this.open = true;
            document.body.style.overflow = 'hidden';
        },

        close() {
            this.open = false;
            document.body.style.overflow = '';
        },
    });
});