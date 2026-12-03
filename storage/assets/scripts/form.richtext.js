/*!
 * Form RichText 1.1 : extension « éditeur de texte riche » pour Form 2.1 (Tailwind CSS).
 * Aucune dépendance. À charger APRÈS form.js.
 *
 * PRÉREQUIS
 *  - Form 2.1+ (form.js : Form.register, Form.open, Form._) et Tailwind CSS v3.4+ (ou v4), mode sombre actif.
 *  - Si vous compilez Tailwind, ajoutez ce fichier à "content" (classes écrites en entier).
 *  - Conseil : { size: '4xl', closeOnEsc: false } sur le formulaire (Échap fermerait sinon tout le formulaire).
 *    Sans "size", la boîte est élargie automatiquement (option widen: false pour désactiver).
 *
 * NOTES DE SÉCURITÉ / MAINTENANCE
 *  - Toute valeur HTML qui entre dans l'éditeur (setValue, undo/redo, collage, insertion de lien/image) passe par sanitize().
 *  - Si vous modifiez toggleCode(), conservez esc() : le texte sélectionné est inséré via insertHTML.
 *  - document.execCommand est déprécié mais encore supporté partout : c'est la dépendance principale à migrer à terme.
 *  - Les URL « //hote.tld » (protocole implicite) sont acceptées comme des liens externes normaux.
 *  - Le remplacement (Rechercher/Remplacer) est purement textuel : « <b> » est inséré comme texte, jamais interprété.
 *
 * UTILISATION
 *    const data = await Form.edit({
 *        title: 'Article', size: '4xl', closeOnEsc: false,
 *        values: { title: 'Bonjour', body: '<p>Contenu…</p>' },
 *        fields: [
 *            { name: 'title', label: 'Titre', type: 'text', required: true },
 *            { name: 'body', label: 'Contenu', type: 'richtext', required: true, minHeight: 300,
 *              uploadImage: async (file) => { ...envoi...; return 'https://cdn/x.png'; } },
 *        ],
 *    });
 *    // fluide :
 *    await Form.instance({ variant: 'new', size: '4xl' }).text('title', { label: 'Titre' }).richtext('body', { label: 'Contenu' }).open();
 *
 *  Valeur retournée : HTML assaini (chaîne vide si l'éditeur est vide) ; output: 'text' pour du texte brut.
 *
 * OPTIONS DU CHAMP (type: 'richtext')
 *    toolbar      'full' (défaut) | 'standard' | 'basic' | 'minimal' | false | [ 'bold', 'italic', '|', 'link', '>', 'source' ]
 *                 éléments : undo redo block font size bold italic underline strike sub sup code color highlight clear
 *                 alignLeft alignCenter alignRight alignJustify lineHeight dir ul ol check outdent indent quote codeblock
 *                 hr link unlink image table symbol find source fullscreen ; '|' séparateur, '>' pousse la suite à droite
 *    minHeight (240), maxHeight (520) : hauteur de la zone d'édition (nombre = px, ou chaîne CSS)
 *    placeholder, minLength, maxLength (comptés en caractères de texte), counter, hint, required...
 *    output       'html' (défaut) | 'text'
 *    markdown     true : raccourcis « # », « - », « 1. », « > », « [] », « ``` », « --- » (puis Entrée)
 *    pastePlain   false : true = coller toujours en texte brut
 *    uploadImage  async (file) => url | { url } : envoi serveur (sinon l'image est intégrée en base64)
 *    maxImageSize 2 Mo (octets) ; fonts [{ label, value }] ; sizes [px] ; colors [ '#rrggbb' ] ; symbols [ '©' ]
 *    lineHeights ; spellcheck (true) ; footer (true) ; widen (true)
 *
 * RACCOURCIS (Ctrl ou ⌘)
 *    B I U gras/italique/souligné · Shift+X barré · , indice · . exposant · K lien · H rechercher/remplacer
 *    \ effacer la mise en forme · Z annuler · Y ou Shift+Z rétablir · Shift+L/E/R/J alignements
 *    Shift+7 liste numérotée · Shift+8 liste à puces · Alt+0…6 paragraphe / titres · Tab/Shift+Tab (listes, tableaux)
 *
 * API : Form.richtext.sanitize(html) · Form.richtext.textOf(html) · Form.richtext.configure({ labels, defaults })
 *       L'objet retourné par le champ expose aussi destroy() (libère écouteurs, timers et observateurs).
 */
(function (global) {
    'use strict';

    const Form = global.Form;
    if (!Form || !Form._ || typeof Form.register !== 'function') {
        throw new Error('Form RichText : chargez form.js (Form 2.1+) avant cette extension.');
    }
    if (typeof Form.open !== 'function') {
        throw new Error('Form RichText : Form.open est requis (Form 2.1+) pour les dialogues lien / image / recherche.');
    }
    const { h, BOX_OK, BOX_ERR, addCls, rmCls, swapCls, swapBorder } = Form._;

    const MODAL_Z = 100010; // dialogues secondaires (lien, image…) : toujours au-dessus du plein écran
    const FULL_Z = 100000;

    /* ==========================================================
     * Libellés et options par défaut
     * ========================================================== */
    const L = {
        toolbar: 'Barre d\'outils de mise en forme',
        placeholder: 'Saisissez votre contenu…',
        undo: 'Annuler', redo: 'Rétablir',
        block: 'Style de paragraphe', font: 'Police', size: 'Taille',
        bold: 'Gras', italic: 'Italique', underline: 'Souligné', strike: 'Barré', sub: 'Indice', sup: 'Exposant',
        code: 'Code en ligne', color: 'Couleur du texte', highlight: 'Surlignage', clear: 'Effacer la mise en forme',
        alignLeft: 'Aligner à gauche', alignCenter: 'Centrer', alignRight: 'Aligner à droite', alignJustify: 'Justifier',
        lineHeight: 'Interligne', dir: 'Direction droite à gauche',
        ul: 'Liste à puces', ol: 'Liste numérotée', check: 'Liste de tâches',
        outdent: 'Diminuer le retrait', indent: 'Augmenter le retrait',
        quote: 'Citation', codeblock: 'Bloc de code', hr: 'Ligne horizontale',
        link: 'Lien', unlink: 'Retirer le lien', image: 'Image', table: 'Tableau', symbol: 'Caractères spéciaux',
        find: 'Rechercher et remplacer', source: 'Code source HTML', fullscreen: 'Plein écran',
        paragraph: 'Paragraphe', heading: 'Titre', fontPh: 'Police', sizePh: 'Taille', lhPh: 'Interligne',
        auto: 'Automatique', custom: 'Couleur personnalisée', apply: 'Appliquer', insert: 'Insérer',
        editLink: 'Modifier le lien', url: 'Adresse (URL)', linkText: 'Texte affiché', linkTitle: 'Info-bulle',
        newTab: 'Ouvrir dans un nouvel onglet', badUrl: 'Adresse invalide ou non autorisée.',
        insertImage: 'Insérer une image', imageProps: 'Propriétés de l\'image', imageUrl: 'Adresse de l\'image (URL)',
        imageFile: 'ou importer un fichier', imageAlt: 'Texte alternatif (accessibilité)', imageWidth: 'Largeur', imageAlign: 'Position',
        wAuto: 'Automatique', inline: 'Dans le texte', floatLeft: 'Flottante à gauche', centered: 'Centrée', floatRight: 'Flottante à droite',
        notImage: 'Ce fichier n\'est pas une image valide.', tooBig: 'Image trop volumineuse (max {n}).', uploading: 'Envoi de l\'image…', uploadFail: 'Échec de l\'envoi de l\'image.',
        headerRow: 'Ligne d\'en-tête', rowAbove: 'Ligne au-dessus', rowBelow: 'Ligne en dessous', colLeft: 'Colonne à gauche', colRight: 'Colonne à droite',
        delRow: 'Supprimer la ligne', delCol: 'Supprimer la colonne', toggleHeader: 'Ligne d\'en-tête', cellColor: 'Fond de cellule', delTable: 'Supprimer le tableau',
        removeImage: 'Supprimer l\'image', findTitle: 'Rechercher et remplacer', findLabel: 'Rechercher', replaceLabel: 'Remplacer par',
        matchCase: 'Respecter la casse', replaceAll: 'Remplacer toutes les occurrences', replace: 'Remplacer',
        replaced: '{n} occurrence(s) remplacée(s).', notFound: 'Aucune occurrence trouvée.',
        words: '{n} mot(s)', chars: '{n} caractère(s)', noSel: 'Sélectionnez d\'abord du texte.',
        listFail: 'Impossible de créer la liste de tâches ici.',
        tooShort: (n) => `${n} caractères minimum.`, tooLong: (n) => `${n} caractères maximum.`,
    };

    const DEFAULTS = {
        toolbar: 'full', minHeight: 240, maxHeight: 520, output: 'html', markdown: true, pastePlain: false,
        spellcheck: true, footer: true, widen: true, maxImageSize: 2 * 1024 * 1024, uploadImage: null,
    };

    const SIZES = [10, 12, 14, 16, 18, 20, 24, 28, 32, 36, 48, 64];
    const LINE_HEIGHTS = ['1', '1.15', '1.5', '1.75', '2', '2.5'];
    const FONTS = [
        { label: 'Sans-serif', value: 'ui-sans-serif, system-ui, sans-serif' },
        { label: 'Serif', value: 'ui-serif, Georgia, serif' },
        { label: 'Monospace', value: 'ui-monospace, Menlo, Consolas, monospace' },
        { label: 'Arial', value: 'Arial, Helvetica, sans-serif' },
        { label: 'Verdana', value: 'Verdana, Geneva, sans-serif' },
        { label: 'Trebuchet MS', value: '\'Trebuchet MS\', sans-serif' },
        { label: 'Georgia', value: 'Georgia, serif' },
        { label: 'Times New Roman', value: '\'Times New Roman\', Times, serif' },
        { label: 'Courier New', value: '\'Courier New\', Courier, monospace' },
    ];
    // 8 teintes × 5 nuances (clair → foncé), lues ligne par ligne
    const HUES = [
        ['#f9fafb', '#d1d5db', '#6b7280', '#374151', '#000000'],
        ['#fee2e2', '#fca5a5', '#ef4444', '#b91c1c', '#7f1d1d'],
        ['#ffedd5', '#fdba74', '#f97316', '#c2410c', '#7c2d12'],
        ['#fef3c7', '#fcd34d', '#f59e0b', '#b45309', '#78350f'],
        ['#dcfce7', '#86efac', '#22c55e', '#15803d', '#14532d'],
        ['#ccfbf1', '#5eead4', '#14b8a6', '#0f766e', '#134e4a'],
        ['#e0f2fe', '#7dd3fc', '#0ea5e9', '#0369a1', '#0c4a6e'],
        ['#dbeafe', '#93c5fd', '#3b82f6', '#1d4ed8', '#1e3a8a'],
    ];
    const COLORS = [0, 1, 2, 3, 4].flatMap((r) => HUES.map((col) => col[r]));
    const SYMBOLS = ['©', '®', '™', '€', '£', '¥', '$', '§', '¶', '†', '‡', '•', '…', '–', '—', '«', '»', '‹', '›', '°', '±', '×', '÷', '≠', '≈', '≤', '≥', '∞', 'µ', 'π', 'Ω', 'Σ', 'Δ', '←', '→', '↑', '↓', '↔', '✓', '✗', '★', '☆', '♥', '½', '¼', '¾', '²', '³', '‰', '😀', '😂', '😍', '👍', '🙏', '🎉', '✅', '❌', '⚠️', '💡', '🔥', '⭐'];

    const PRESETS = {
        full: ['undo', 'redo', '|', 'block', 'font', 'size', '|', 'bold', 'italic', 'underline', 'strike', 'sub', 'sup', 'code', '|', 'color', 'highlight', 'clear', '|',
            'alignLeft', 'alignCenter', 'alignRight', 'alignJustify', 'lineHeight', 'dir', '|', 'ul', 'ol', 'check', 'outdent', 'indent', '|',
            'quote', 'codeblock', 'hr', '|', 'link', 'unlink', 'image', 'table', 'symbol', '|', 'find', '>', 'source', 'fullscreen'],
        standard: ['undo', 'redo', '|', 'block', 'size', '|', 'bold', 'italic', 'underline', 'strike', '|', 'color', 'highlight', '|',
            'alignLeft', 'alignCenter', 'alignRight', '|', 'ul', 'ol', 'check', '|', 'link', 'image', 'table', '>', 'fullscreen'],
        basic: ['bold', 'italic', 'underline', '|', 'ul', 'ol', '|', 'link'],
        minimal: ['bold', 'italic', '|', 'link'],
    };

    /* ==========================================================
     * Utilitaires
     * ========================================================== */
    const px = (n) => (typeof n === 'number' ? `${n}px` : String(n));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#39;' }[c]));
    const fmt = (s, n) => s.replace('{n}', n);
    const BLOCK_SEL = 'p,div,h1,h2,h3,h4,h5,h6,li,blockquote,pre,td,th';
    const BLOCK_TAGS = new Set(['P', 'DIV', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'BLOCKQUOTE', 'PRE', 'UL', 'OL', 'LI', 'TABLE', 'HR', 'FIGURE']);
    const MAC = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || '');
    const MOD = MAC ? '⌘' : 'Ctrl+';
    const NON_EMPTY_IMG = 'img[src]:not([src=""])';

    /* ==========================================================
     * Assainissement HTML (liste blanche stricte)
     * ========================================================== */
    const MAX_DEPTH = 100;        // profondeur maximale conservée
    const MAX_NODES = 10000;      // nombre maximal d'éléments conservés
    const MAX_HTML = 5000000;     // taille maximale analysée (caractères)

    const TAGS = new Set('P DIV BR H1 H2 H3 H4 H5 H6 BLOCKQUOTE PRE CODE UL OL LI A STRONG B EM I U S STRIKE DEL INS SUB SUP SPAN MARK SMALL HR IMG TABLE THEAD TBODY TFOOT TR TH TD COLGROUP COL CAPTION FIGURE FIGCAPTION'.split(' '));
    const DROP = new Set('SCRIPT STYLE IFRAME OBJECT EMBED NOSCRIPT TEMPLATE TITLE META LINK HEAD SVG MATH FORM INPUT BUTTON SELECT TEXTAREA AUDIO VIDEO CANVAS APPLET FRAME FRAMESET BASE'.split(' '));
    const ATTRS = {
        A: ['href', 'title', 'target', 'rel'], IMG: ['src', 'alt', 'title', 'width', 'height', 'loading', 'referrerpolicy'],
        TD: ['colspan', 'rowspan'], TH: ['colspan', 'rowspan', 'scope'], COL: ['span'],
        OL: ['start', 'type', 'reversed'], UL: ['data-checklist'], LI: ['data-checked'],
        '*': ['style', 'dir', 'lang'],
    };
    const STYLE_OK = new Set(['color', 'background-color', 'font-size', 'font-family', 'font-weight', 'font-style', 'text-decoration', 'text-decoration-line',
        'text-align', 'line-height', 'margin', 'margin-left', 'margin-right', 'padding-left', 'width', 'height', 'max-width', 'float', 'display', 'vertical-align',
        'letter-spacing', 'text-indent']);
    // Valeurs CSS dangereuses : fonctions pouvant charger une ressource ou référencer autre chose, échappements, commentaires
    const BAD_VAL = /url\s*\(|image-set|image\s*\(|element\s*\(|cross-fade|paint\s*\(|var\s*\(|attr\s*\(|env\s*\(|expression|javascript:|vbscript:|data:|@import|behaviou?r|binding|\/\*|\*\/|[<>\\{}]/i;
    const SAFE_CHARS = /^[\w\s#%.,()'"+/-]*$/;
    const COLOR_VAL = /^(#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([\d\s.,%/a-z]+\)|[a-z]+)$/i;
    const FAMILY_VAL = /^[\p{L}\p{N}\s,'"_-]{1,120}$/u;
    const SCHEME = /^([a-z][a-z0-9+.-]*):/i;
    const strip = (u) => String(u || '').replace(/[\u0000-\u0020\u007f-\u009f\u200b-\u200f\u2028\u2029\ufeff]+/g, '');
    const MAIL_RE = /^mailto:[^\s@?&<>"']+@[^\s@?&<>"']+\.[^\s@?&<>"']+$/i;
    const TEL_RE = /^tel:[+\d().-]{3,30}$/i;
    const safeHref = (u) => {
        const c = strip(u);
        const m = SCHEME.exec(c);
        if (!m) return true;
        const s = m[1].toLowerCase();
        if (s === 'http' || s === 'https') return true;
        if (s === 'mailto') return MAIL_RE.test(c); // pas de ?subject= / ?body= / ?cc=
        if (s === 'tel') return TEL_RE.test(c);
        return false;
    };
    const safeSrc = (u) => {
        const c = strip(u);
        const m = SCHEME.exec(c);
        if (!m || /^https?$/i.test(m[1])) return true;
        return /^data:image\/(png|jpe?g|gif|webp|avif|bmp);base64,[a-z0-9+/=]+$/i.test(c);
    };

    function cleanStyle(css) {
        const out = [];
        String(css || '').split(';').forEach((decl) => {
            const i = decl.indexOf(':');
            if (i < 1) return;
            const prop = decl.slice(0, i).trim().toLowerCase();
            const val = decl.slice(i + 1).replace(/\s*!important\s*$/i, '').trim();
            if (!STYLE_OK.has(prop) || !val || val.length > 200) return;
            if (BAD_VAL.test(val) || !SAFE_CHARS.test(val)) return;
            if ((prop === 'color' || prop === 'background-color') && !COLOR_VAL.test(val)) return;
            if (prop === 'font-family' && !FAMILY_VAL.test(val)) return;
            if (prop === 'display' && !/^(block|inline)$/i.test(val)) return;
            if (prop === 'float' && !/^(left|right|none)$/i.test(val)) return;
            if (typeof CSS !== 'undefined' && CSS.supports && !CSS.supports(prop, val)) return; // valeur syntaxiquement invalide
            out.push(`${prop}: ${val}`);
        });
        return out.join('; ');
    }

    const FONT_SIZES = ['10px', '13px', '16px', '18px', '24px', '32px', '48px'];

    function sanitize(html) {
        const src0 = String(html ?? '');
        const doc = new DOMParser().parseFromString(src0.length > MAX_HTML ? src0.slice(0, MAX_HTML) : src0, 'text/html'); // document inerte : rien ne s'exécute
        const out = document.createElement('div');
        let count = 0;
        const walk = (src, dst, depth) => {
            if (depth > MAX_DEPTH) return;
            src.childNodes.forEach((n) => {
                if (count > MAX_NODES) return;
                if (n.nodeType === 3) { dst.appendChild(document.createTextNode(n.nodeValue)); return; }
                if (n.nodeType !== 1) return;
                if (n.namespaceURI !== 'http://www.w3.org/1999/xhtml') return;
                const tag = n.localName.toUpperCase();
                if (DROP.has(tag)) return;
                if (!TAGS.has(tag) && tag !== 'FONT') { walk(n, dst, depth + 1); return; } // balise inconnue : on garde le contenu
                if ((tag === 'B' || tag === 'STRONG') && /font-weight:\s*(normal|400)/i.test(n.getAttribute('style') || '')) { walk(n, dst, depth + 1); return; } // enveloppe Google Docs
                count += 1;
                let el;
                if (tag === 'FONT') {
                    el = document.createElement('span');
                    const st = [];
                    const size = n.getAttribute('size');
                    if (size && /^[1-6]$/.test(size)) st.push(`font-size: ${FONT_SIZES[Number(size) - 1]}`); // « 7 » : géré par l'éditeur (convertFonts)
                    const c = n.getAttribute('color');
                    const f = n.getAttribute('face');
                    if (c && /^[#\w(),.\s%-]{1,40}$/.test(c)) st.push(`color: ${c}`);
                    if (f && /^[\w\s,'"-]{1,80}$/.test(f)) st.push(`font-family: ${f}`);
                    const s = cleanStyle(`${st.join(';')};${n.getAttribute('style') || ''}`);
                    if (s) el.setAttribute('style', s);
                } else {
                    el = document.createElement(tag.toLowerCase());
                    const allowed = (ATTRS[tag] || []).concat(ATTRS['*']);
                    Array.from(n.attributes).forEach((a) => {
                        const name = a.name.toLowerCase();
                        let v = a.value;
                        if (!allowed.includes(name)) return;
                        if (name === 'href' && !safeHref(v)) return;
                        if (name === 'src' && !safeSrc(v)) return;
                        if (name === 'style') { v = cleanStyle(v); if (!v) return; }
                        if (name === 'target' && v !== '_blank') return;
                        if (name === 'data-checked' && (v !== 'true' || tag !== 'LI')) return;
                        if (name === 'data-checklist' && tag !== 'UL') return;
                        if ((name === 'width' || name === 'height') && !/^\d+(\.\d+)?%?$/.test(v)) return;
                        if ((name === 'colspan' || name === 'rowspan' || name === 'span' || name === 'start') && !/^\d{1,3}$/.test(v)) return;
                        if (name === 'dir' && !/^(ltr|rtl)$/i.test(v)) return;
                        if (name === 'lang' && !/^[a-z-]{2,12}$/i.test(v)) return;
                        if (name === 'loading' && !/^(lazy|eager)$/i.test(v)) return;
                        if (name === 'referrerpolicy' && !/^(no-referrer|no-referrer-when-downgrade|same-origin|origin|strict-origin|strict-origin-when-cross-origin)$/i.test(v)) return;
                        el.setAttribute(name, v);
                    });
                    if (tag === 'A' && el.getAttribute('target') === '_blank') el.setAttribute('rel', 'noopener noreferrer');
                }
                walk(n, el, depth + 1);
                dst.appendChild(el);
            });
        };
        walk(doc.body, out, 0);
        return out.innerHTML;
    }

    function textOf(html) {
        const body = new DOMParser().parseFromString(String(html ?? ''), 'text/html').body;
        let out = '';
        const walk = (n) => {
            n.childNodes.forEach((c) => {
                if (c.nodeType === 3) { out += c.nodeValue; return; }
                if (c.nodeType !== 1) return;
                if (c.nodeName === 'BR') { out += '\n'; return; }
                walk(c);
                if (BLOCK_TAGS.has(c.nodeName) || c.nodeName === 'TR') out += '\n';
                else if (c.nodeName === 'TD' || c.nodeName === 'TH') out += '\t';
            });
        };
        walk(body);
        return out.replace(/\n{3,}/g, '\n\n').trim();
    }

    function hasContent(html) {
        const body = new DOMParser().parseFromString(String(html ?? ''), 'text/html').body;
        return body.textContent.trim() !== '' || !!body.querySelector(`${NON_EMPTY_IMG},hr,table`);
    }

    function normUrl(u) {
        const s = String(u || '').trim();
        if (!s || SCHEME.test(s) || /^[#/.]/.test(s)) return s;
        if (/^[^\s@?&<>]+@[^\s@?&<>]+\.[^\s@?&<>]+$/.test(s)) return `mailto:${s}`;
        if (/^[\w-]+(\.[\w-]+)+(\/|$|\?|#)/.test(s)) return `https://${s}`;
        return s;
    }

    const formatSource = (html) => html
        .replace(/(<\/(?:p|div|h[1-6]|li|ul|ol|blockquote|pre|table|thead|tbody|tfoot|tr|figure)>|<hr\s*\/?>)/gi, '$1\n')
        .replace(/(<(?:ul|ol|table|thead|tbody|tr)(?:\s[^>]*)?>)/gi, '$1\n')
        .trim();

    // Vérifie les « magic bytes » : le contenu doit correspondre à une image réelle (PNG, JPEG, GIF, WebP, BMP, AVIF)
    async function sniffImage(file) {
        try {
            const b = new Uint8Array(await file.slice(0, 16).arrayBuffer());
            const asc = (i, n) => String.fromCharCode(...Array.from(b.slice(i, i + n)));
            if (b[0] === 0x89 && asc(1, 3) === 'PNG') return 'image/png';
            if (b[0] === 0xff && b[1] === 0xd8) return 'image/jpeg';
            if (asc(0, 3) === 'GIF') return 'image/gif';
            if (asc(0, 4) === 'RIFF' && asc(8, 4) === 'WEBP') return 'image/webp';
            if (asc(0, 2) === 'BM') return 'image/bmp';
            if (asc(4, 4) === 'ftyp' && /^avi[fs]$/.test(asc(8, 4))) return 'image/avif';
            return '';
        } catch (e) { return false; }
    }

    // Fichiers image d'un DataTransfer (files, sinon items : Safari)
    function imageFilesOf(dt) {
        const out = Array.from((dt && dt.files) || []);
        if (!out.length && dt && dt.items) {
            Array.from(dt.items).forEach((it) => {
                if (it.kind === 'file') { const f = it.getAsFile(); if (f) out.push(f); }
            });
        }
        return out.filter((f) => /^image\//.test(f.type));
    }

    /* ==========================================================
     * Styles du contenu (injectés une seule fois)
     * ========================================================== */
    const CSS = `
.frt-content{--frt-accent:#2563eb;--frt-link:#2563eb;position:relative;outline:none;line-height:1.6;word-break:break-word;overflow-wrap:anywhere}
.dark .frt-content{--frt-accent:#3b82f6;--frt-link:#60a5fa}
@media (prefers-color-scheme:dark){html:not(.dark):not(.light) .frt-content{--frt-accent:#3b82f6;--frt-link:#60a5fa}}
.frt-content>:first-child{margin-top:0}
.frt-content p{margin:0 0 .75em}
.frt-content h1,.frt-content h2,.frt-content h3,.frt-content h4,.frt-content h5,.frt-content h6{font-weight:700;line-height:1.25;margin:1em 0 .5em}
.frt-content h1{font-size:2em}.frt-content h2{font-size:1.6em}.frt-content h3{font-size:1.35em}
.frt-content h4{font-size:1.15em}.frt-content h5{font-size:1em}.frt-content h6{font-size:.9em;text-transform:uppercase;letter-spacing:.04em}
.frt-content ul{list-style:disc;padding-left:1.6em;margin:0 0 .75em}
.frt-content ol{list-style:decimal;padding-left:1.6em;margin:0 0 .75em}
.frt-content ul ul{list-style:circle}.frt-content ol ol{list-style:lower-alpha}
.frt-content li{margin:.15em 0}
.frt-content blockquote{margin:0 0 .75em;padding:.2em 1em;border-left:4px solid color-mix(in srgb,currentColor 30%,transparent);font-style:italic}
.frt-content pre{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.875em;white-space:pre-wrap;background:color-mix(in srgb,currentColor 8%,transparent);border-radius:.5rem;padding:.75em 1em;margin:0 0 .75em;overflow-x:auto}
.frt-content code{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.875em;background:color-mix(in srgb,currentColor 10%,transparent);border-radius:.25rem;padding:.1em .35em}
.frt-content pre code{background:none;padding:0}
.frt-content a{color:var(--frt-link);text-decoration:underline;cursor:pointer}
.frt-content hr{border:0;border-top:2px solid color-mix(in srgb,currentColor 20%,transparent);margin:1.25em 0}
.frt-content img{max-width:100%;height:auto;border-radius:.25rem}
.frt-content img[data-frt-sel]{outline:2px solid var(--frt-accent);outline-offset:2px}
.frt-content table{border-collapse:collapse;width:100%;table-layout:fixed;margin:0 0 .75em}
.frt-content td,.frt-content th{border:1px solid color-mix(in srgb,currentColor 25%,transparent);padding:.4em .6em;vertical-align:top;min-width:2em}
.frt-content th{background:color-mix(in srgb,currentColor 7%,transparent);font-weight:600;text-align:left}
.frt-content ul[data-checklist]{list-style:none;padding-left:0}
.frt-content ul[data-checklist]>li{position:relative;padding-left:1.75em}
.frt-content ul[data-checklist]>li::before{content:'';position:absolute;left:0;top:.3em;width:1.05em;height:1.05em;box-sizing:border-box;border:2px solid color-mix(in srgb,currentColor 55%,transparent);border-radius:.25em;cursor:pointer}
.frt-content ul[data-checklist]>li[data-checked=true]{opacity:.7;text-decoration:line-through}
.frt-content ul[data-checklist]>li[data-checked=true]::before{border-color:var(--frt-accent);background:var(--frt-accent) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath d='M3.5 8.5l3 3 6-7' fill='none' stroke='white' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/80% no-repeat}
.frt-content.frt-empty::before{content:attr(data-placeholder);position:absolute;pointer-events:none;opacity:.45}
.frt-bar.frt-source .frt-btn:not([data-always]),.frt-bar.frt-source .frt-ctl{opacity:.35;pointer-events:none}
`;
    let styled = false;
    function injectStyle() {
        if (styled || typeof document === 'undefined') return;
        styled = true;
        const s = document.createElement('style');
        s.setAttribute('data-form-richtext', '');
        s.textContent = CSS;
        document.head.appendChild(s);
    }

    /* ==========================================================
     * Icônes
     * ========================================================== */
    const S = (d) => `<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
    const ICON = {
        undo: S('M9 14L4 9l5-5M4 9h10.5a5.5 5.5 0 010 11H11'),
        redo: S('M15 14l5-5-5-5M20 9H9.5a5.5 5.5 0 000 11H13'),
        alignLeft: S('M3 6h18M3 10h12M3 14h18M3 18h12'),
        alignCenter: S('M3 6h18M6 10h12M3 14h18M6 18h12'),
        alignRight: S('M3 6h18M9 10h12M3 14h18M9 18h12'),
        alignJustify: S('M3 6h18M3 10h18M3 14h18M3 18h18'),
        ul: S('M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01'),
        ol: S('M10 6h11M10 12h11M10 18h11M4 4.5l1.5-.5V9M3.5 13h3l-3 3.5h3'),
        check: S('M4 5h4v4H4zM11 7h9M4 14h4v4H4zM11 16h9'),
        indent: S('M3 6h18M11 10h10M11 14h10M3 18h18M3 9l3 3-3 3'),
        outdent: S('M3 6h18M11 10h10M11 14h10M3 18h18M6 9l-3 3 3 3'),
        quote: S('M7 17c-2 0-3-1-3-3 0-3 2-5 4-6M17 17c-2 0-3-1-3-3 0-3 2-5 4-6'),
        codeblock: S('M8 8l-5 4 5 4M16 8l5 4-5 4M14 5l-4 14'),
        hr: S('M3 12h18M7 7h.01M12 7h.01M17 7h.01M7 17h.01M12 17h.01M17 17h.01'),
        link: S('M10 13a5 5 0 007.07 0l3-3a5 5 0 00-7.07-7.07l-1 1M14 11a5 5 0 00-7.07 0l-3 3a5 5 0 007.07 7.07l1-1'),
        unlink: S('M10 13a5 5 0 007.07 0l3-3a5 5 0 00-7.07-7.07l-1 1M14 11a5 5 0 00-7.07 0l-3 3a5 5 0 007.07 7.07l1-1M3 3l18 18'),
        image: S('M4 5h16v14H4zM4 16l4-4 4 4 3-3 5 5M9 9.5h.01'),
        table: S('M3 5h18v14H3zM3 10h18M3 15h18M9 5v14M15 5v14'),
        clear: S('M5 5h10M10 5l-2 14M14 14l6 6M20 14l-6 6'),
        find: S('M11 4a7 7 0 100 14 7 7 0 000-14zM21 21l-5-5'),
        fullscreen: S('M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5'),
        lineHeight: S('M8 6h13M8 12h13M8 18h13M4 4v16M2 6l2-2 2 2M2 18l2 2 2-2'),
        trash: S('M4 7h16M10 11v6M14 11v6M6 7l1 12h10l1-12M9 7V4h6v3'),
    };

    /* ==========================================================
     * Composant principal
     * ========================================================== */
    const BTN = 'frt-btn inline-flex h-8 min-w-8 items-center justify-center gap-1 rounded-md px-1.5 text-xs font-semibold text-gray-600 transition hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 aria-pressed:bg-blue-100 aria-pressed:text-blue-700 dark:text-gray-300 dark:hover:bg-gray-700 dark:aria-pressed:bg-blue-500/25 dark:aria-pressed:text-blue-200';
    const CTL = 'frt-ctl h-8 max-w-[9rem] rounded-md border border-gray-200 bg-white px-1.5 text-xs text-gray-700 outline-none transition hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:[color-scheme:dark]';
    const POP = 'absolute z-30 rounded-lg border border-gray-200 bg-white p-2 text-gray-800 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100';
    const MENU_ITEM = 'block w-full rounded-md px-2 py-1 text-left text-xs text-gray-700 transition hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-200 dark:hover:bg-gray-700';
    const FS_ED = ['mx-auto', 'w-full', 'max-w-4xl'];
    const HAS_INERT = typeof HTMLElement !== 'undefined' && 'inert' in HTMLElement.prototype;

    function createEditor({ id, field, changed, getForm }) {
        injectStyle();
        const o = Object.assign({}, DEFAULTS, field);
        const qs = (c) => { try { return document.queryCommandState(c); } catch (e) { return false; } };

        /* --- structure --- */
        const shell = h('div', 'min-w-0');
        const root = h('div', `frt-root relative flex flex-col rounded-lg border bg-white text-sm text-gray-900 shadow-sm transition focus-within:ring-2 focus-within:ring-blue-500/30 dark:bg-gray-900 dark:text-gray-100 ${BOX_OK}`);
        root.setAttribute('data-no-zoom', '');
        const sentinel = h('button', 'hidden', { type: 'button', tabindex: '-1', 'aria-hidden': 'true' });
        const bar = h('div', 'frt-bar flex flex-wrap items-center gap-0.5 rounded-t-lg border-b border-gray-200 bg-gray-50 p-1.5 dark:border-gray-700 dark:bg-gray-800/60', { role: 'toolbar', 'aria-label': L.toolbar });
        const tableBar = h('div', 'frt-tablebar hidden flex-wrap items-center gap-0.5 border-b border-gray-200 bg-gray-50/60 px-1.5 py-1 dark:border-gray-700 dark:bg-gray-800/30', { role: 'toolbar', 'aria-label': L.table });
        const scroller = h('div', 'relative min-h-0 flex-1 overflow-y-auto');
        const ed = h('div', 'frt-content px-4 py-3', {
            id, contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true',
            'data-placeholder': field.placeholder || L.placeholder, spellcheck: o.spellcheck ? 'true' : 'false',
        });
        const srcArea = h('textarea', 'hidden w-full resize-none border-0 bg-transparent px-4 py-3 font-mono text-xs leading-relaxed text-gray-800 outline-none dark:text-gray-100', { spellcheck: 'false', 'aria-label': L.source });
        const imgBar = h('div', 'absolute z-20 hidden items-center gap-0.5 rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800');
        const handle = h('div', 'absolute z-20 hidden h-3 w-3 cursor-nwse-resize rounded-sm border-2 border-white bg-blue-600 shadow dark:border-gray-900');
        const footer = h('div', 'flex items-center justify-between gap-3 rounded-b-lg border-t border-gray-200 px-3 py-1 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400');
        const status = h('span', 'min-w-0 truncate', { role: 'status', 'aria-live': 'polite' });
        const counts = h('span', 'shrink-0 tabular-nums');

        ed.style.minHeight = px(o.minHeight);
        srcArea.style.minHeight = px(o.minHeight);
        scroller.style.maxHeight = px(o.maxHeight);
        scroller.append(ed, srcArea, imgBar, handle);
        footer.append(status, counts);
        if (o.toolbar !== false) root.append(bar, tableBar);
        root.append(sentinel, scroller);
        if (o.footer) root.appendChild(footer);
        shell.appendChild(root);

        /* --- état --- */
        let saved = null;      // dernière sélection dans l'éditeur
        let source = false;
        let fullscreen = false;
        let fsAdded = [];      // classes réellement ajoutées à `ed` en plein écran
        let cache = null;      // dernière valeur calculée
        let img = null;        // image sélectionnée
        let pendingSize = null; // taille demandée, valable uniquement pendant l'exécution de applySize
        let internalDrag = false;
        let flashTimer = null;
        let seen = false;
        let idleTicks = 0;
        let destroyed = false;
        let dragCleanup = null;
        let editable = true;
        let openPop = null;
        const toggles = [];    // [bouton, () => bool]
        const hist = { stack: [], idx: -1, timer: null };
        let blockSel = null;
        let fontSel = null;
        let sizeSel = null;
        let lhSel = null;

        /* --- sélection --- */
        const sel = () => document.getSelection();
        const getRange = () => {
            const s = sel();
            if (!s || !s.rangeCount) return null;
            const r = s.getRangeAt(0);
            return ed.contains(r.commonAncestorContainer) ? r : null;
        };
        const curRange = () => getRange() || saved;
        const closestIn = (css) => {
            const r = curRange();
            if (!r) return null;
            let n = r.startContainer;
            if (n.nodeType === 3) n = n.parentElement;
            const el = n && n.closest ? n.closest(css) : null;
            return el && el !== ed && ed.contains(el) ? el : null;
        };
        const placeCaret = (el, atStart = true) => {
            try {
                const r = document.createRange();
                r.selectNodeContents(el);
                r.collapse(atStart);
                const s = sel();
                s.removeAllRanges();
                s.addRange(r);
                saved = r.cloneRange();
            } catch (e) { /* élément détaché ou vide : on ignore */ }
        };
        function restore() {
            if (document.activeElement !== ed) ed.focus({ preventScroll: true });
            if (!getRange()) {
                if (saved && ed.contains(saved.commonAncestorContainer)) {
                    const s = sel();
                    s.removeAllRanges();
                    s.addRange(saved);
                } else placeCaret(ed, false);
            }
        }

        /* --- historique (annuler / rétablir) --- */
        const rawHtml = () => ed.innerHTML.replace(/ data-frt-sel=""/g, '');
        const pathOf = (node) => {
            const p = [];
            while (node && node !== ed) {
                const par = node.parentNode;
                if (!par) return null;
                p.unshift(Array.prototype.indexOf.call(par.childNodes, node));
                node = par;
            }
            return node === ed ? p : null;
        };
        const nodeAt = (p) => p.reduce((n, i) => (n && n.childNodes[i]) || null, ed);
        const lenOf = (n) => (n.nodeType === 3 ? n.nodeValue.length : n.childNodes.length);
        const selSnapshot = () => {
            const r = getRange();
            if (!r) return null;
            const sp = pathOf(r.startContainer);
            const ep = pathOf(r.endContainer);
            return sp && ep ? { sp, so: r.startOffset, ep, eo: r.endOffset } : null;
        };
        const selApply = (s) => {
            if (!s) return;
            const a = nodeAt(s.sp);
            const b = nodeAt(s.ep);
            if (!a || !b) return;
            try {
                const r = document.createRange();
                r.setStart(a, Math.min(s.so, lenOf(a)));
                r.setEnd(b, Math.min(s.eo, lenOf(b)));
                const x = sel();
                x.removeAllRanges();
                x.addRange(r);
                saved = r.cloneRange();
            } catch (e) { /* position introuvable */ }
        };
        function snap() {
            const html = rawHtml();
            if (hist.stack[hist.idx] && hist.stack[hist.idx].html === html) return;
            hist.stack.length = hist.idx + 1;
            hist.stack.push({ html, sel: selSnapshot() });
            if (hist.stack.length > 200) hist.stack.shift();
            hist.idx = hist.stack.length - 1;
        }
        const flushSnap = () => { clearTimeout(hist.timer); snap(); };
        const scheduleSnap = () => { clearTimeout(hist.timer); hist.timer = setTimeout(snap, 400); };
        function applySnap(s) {
            ed.innerHTML = sanitize(s.html) || '<p><br></p>'; // défense en profondeur : jamais de HTML brut réinjecté
            selectImage(null);
            ed.focus({ preventScroll: true });
            selApply(s.sel);
            touch();
            updateState();
        }
        function undo() {
            if (source) return;
            flushSnap();
            if (hist.idx > 0) { hist.idx -= 1; applySnap(hist.stack[hist.idx]); }
        }
        function redo() {
            if (source) return;
            flushSnap();
            if (hist.idx < hist.stack.length - 1) { hist.idx += 1; applySnap(hist.stack[hist.idx]); }
        }

        /* --- valeur --- */
        function refreshMeta() {
            const empty = !(ed.textContent.trim() || ed.querySelector(`${NON_EMPTY_IMG},hr,table`));
            ed.classList.toggle('frt-empty', empty);
            if (!o.footer) return;
            const txt = source ? textOf(srcArea.value) : (ed.innerText || '').trim();
            const words = txt ? txt.split(/\s+/).length : 0;
            const n = txt.length;
            const over = o.maxLength && n > o.maxLength;
            counts.className = `shrink-0 tabular-nums ${over ? 'font-semibold text-red-600 dark:text-red-400' : ''}`;
            counts.textContent = o.maxLength
                ? `${fmt(L.words, words)} · ${n}/${o.maxLength}`
                : `${fmt(L.words, words)} · ${fmt(L.chars, n)}`;
        }
        function ensureBlock() {
            if (!ed.firstChild || (ed.childNodes.length === 1 && ed.firstChild.nodeName === 'BR')) {
                ed.innerHTML = '<p><br></p>';
                if (editable && document.activeElement === ed) placeCaret(ed.firstChild);
                return;
            }
            const loose = Array.from(ed.childNodes).some((n) => (n.nodeType === 3 && n.nodeValue.trim()) || (n.nodeType === 1 && !BLOCK_TAGS.has(n.nodeName)));
            if (loose && document.activeElement === ed) { try { document.execCommand('formatBlock', false, 'p'); } catch (e) { /* ignoré */ } }
            const last = ed.lastElementChild;
            if (last && (last.nodeName === 'TABLE' || last.nodeName === 'HR')) ed.appendChild(Object.assign(document.createElement('p'), { innerHTML: '<br>' }));
        }
        function unwrapEmptySpans() {
            ed.querySelectorAll('span').forEach((s) => { if (!s.attributes.length) s.replaceWith(...s.childNodes); });
        }
        function convertFonts() {
            ed.querySelectorAll('font').forEach((f) => {
                const s = document.createElement('span');
                const st = [];
                const size = f.getAttribute('size');
                if (size) st.push(`font-size: ${size === '7' ? (pendingSize || '16px') : (FONT_SIZES[Number(size) - 1] || '16px')}`);
                const face = f.getAttribute('face');
                if (face) st.push(`font-family: ${face}`);
                const color = f.getAttribute('color');
                if (color) st.push(`color: ${color}`);
                if (f.getAttribute('style')) st.push(f.getAttribute('style'));
                if (st.length) s.setAttribute('style', st.join('; '));
                while (f.firstChild) s.appendChild(f.firstChild);
                f.replaceWith(s);
            });
            unwrapEmptySpans();
        }
        function touch() {
            cache = null;
            refreshMeta();
            changed();
        }
        function commit(now) {
            convertFonts();
            ensureBlock();
            touch();
            if (now) { clearTimeout(hist.timer); snap(); } else scheduleSnap();
        }
        function computeValue() {
            const clean = sanitize(source ? srcArea.value : rawHtml());
            if (!hasContent(clean)) return '';
            return o.output === 'text' ? textOf(clean) : clean;
        }
        function getValue() {
            if (cache === null) cache = computeValue();
            return cache;
        }
        function setValue(v) {
            const clean = sanitize(v);
            ed.innerHTML = clean || '<p><br></p>';
            srcArea.value = formatSource(clean);
            selectImage(null);
            cache = null;
            refreshMeta();
            hist.stack = [];
            hist.idx = -1;
            snap();
        }

        function flash(msg, bad) {
            status.textContent = msg;
            status.className = `min-w-0 truncate ${bad ? 'text-red-600 dark:text-red-400' : ''}`;
            clearTimeout(flashTimer);
            flashTimer = setTimeout(() => { status.textContent = ''; }, 3500);
        }

        /* --- exécution de commandes --- */
        function exec(cmd, val = null, css = false) {
            if (source || !editable) return false;
            flushSnap();
            restore();
            let ok = false;
            try {
                document.execCommand('styleWithCSS', false, css);
                ok = document.execCommand(cmd, false, val);
            } catch (e) { ok = false; }
            commit(true);
            updateState();
            return ok;
        }

        /* --- popovers --- */
        function closePop() {
            if (!openPop) return;
            openPop.el.remove();
            openPop.btn.setAttribute('aria-expanded', 'false');
            document.removeEventListener('mousedown', openPop.away, true);
            openPop = null;
        }
        function togglePop(btn, build, width) {
            if (openPop && openPop.btn === btn) { closePop(); return; }
            closePop();
            const el = h('div', POP, { role: 'dialog' });
            if (width) el.style.width = width;
            build(el);
            const away = (e) => { if (!el.contains(e.target) && !btn.contains(e.target)) closePop(); };
            root.appendChild(el);
            const r = btn.getBoundingClientRect();
            const rr = root.getBoundingClientRect();
            const left = Math.max(4, Math.min(r.left - rr.left, rr.width - el.offsetWidth - 4));
            el.style.left = `${left}px`;
            el.style.top = `${r.bottom - rr.top + 4}px`;
            btn.setAttribute('aria-expanded', 'true');
            document.addEventListener('mousedown', away, true);
            openPop = { el, btn, away };
            const first = el.querySelector('button,input');
            if (first && first.tagName === 'BUTTON') first.focus({ preventScroll: true });
        }
        const noFocusSteal = (el) => el.addEventListener('mousedown', (e) => { if (e.target.tagName !== 'INPUT') e.preventDefault(); });

        function palette(pop, onPick, autoLabel) {
            pop.style.width = '14.5rem';
            noFocusSteal(pop);
            if (autoLabel) {
                const a = h('button', `${MENU_ITEM} mb-1.5 border border-gray-200 dark:border-gray-600`, { type: 'button', text: autoLabel });
                a.addEventListener('click', () => { closePop(); onPick(null); });
                pop.appendChild(a);
            }
            const grid = h('div', 'grid grid-cols-8 gap-1');
            (o.colors || COLORS).forEach((c) => {
                const b = h('button', 'h-5 w-5 rounded border border-black/10 transition hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-white/20', { type: 'button', title: c, 'aria-label': c });
                b.style.backgroundColor = c;
                b.addEventListener('click', () => { closePop(); onPick(c); });
                grid.appendChild(b);
            });
            pop.appendChild(grid);
            const row = h('label', 'mt-2 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300');
            const picker = h('input', 'h-6 w-9 cursor-pointer rounded border border-gray-300 bg-white p-0.5 dark:border-gray-600 dark:bg-gray-900', { type: 'color', value: '#2563eb' });
            picker.addEventListener('change', () => { closePop(); onPick(picker.value); });
            row.append(picker, h('span', '', { text: L.custom }));
            pop.appendChild(row);
        }

        /* --- construction des boutons --- */
        function btn(title, content, run, opt = {}) {
            const b = h('button', opt.cls || BTN, {
                type: 'button', title: opt.key ? `${title} (${MOD}${opt.key})` : title, 'aria-label': title,
                'data-always': opt.always ? '' : null, 'aria-pressed': opt.state ? 'false' : null, 'aria-haspopup': opt.pop ? 'dialog' : null, 'aria-expanded': opt.pop ? 'false' : null,
            });
            if (opt.text) b.textContent = content; else b.innerHTML = content;
            b.addEventListener('mousedown', (e) => e.preventDefault());
            b.addEventListener('click', () => run(b));
            if (opt.state) toggles.push([b, opt.state]);
            return b;
        }
        function select(title, options, onChange, cls = '') {
            const s = h('select', `${CTL} ${cls}`, { title, 'aria-label': title });
            options.forEach(([v, t]) => s.appendChild(h('option', '', { value: v, text: t })));
            s.addEventListener('change', () => { const v = s.value; if (v !== '') onChange(v); });
            return s;
        }

        /* --- formats --- */
        const BLOCKS = [['p', L.paragraph], ['h1', `${L.heading} 1`], ['h2', `${L.heading} 2`], ['h3', `${L.heading} 3`], ['h4', `${L.heading} 4`], ['h5', `${L.heading} 5`], ['h6', `${L.heading} 6`], ['blockquote', L.quote], ['pre', L.codeblock]];
        function setBlock(tag) {
            if (tag === 'blockquote') { toggleQuote(true); return; }
            if (tag === 'pre') { toggleCodeBlock(true); return; }
            if (closestIn('blockquote')) toggleQuote(false);
            if (closestIn('pre')) toggleCodeBlock(false);
            exec('formatBlock', `<${tag}>`);
        }
        function toggleQuote(force) {
            restore();
            const bq = closestIn('blockquote');
            if (bq && force !== true) { flushSnap(); bq.replaceWith(...bq.childNodes); commit(true); }
            else if (!bq) exec('formatBlock', '<blockquote>');
            updateState();
        }
        function toggleCodeBlock(force) {
            restore();
            const pre = closestIn('pre');
            if (pre && force !== true) {
                flushSnap();
                const p = document.createElement('p');
                p.innerHTML = pre.innerHTML || '<br>';
                pre.replaceWith(p);
                placeCaret(p, false);
                commit(true);
            } else if (!pre) exec('formatBlock', '<pre>');
            updateState();
        }
        function toggleCode() {
            restore();
            const c = closestIn('code');
            if (c && !closestIn('pre')) { flushSnap(); c.replaceWith(...c.childNodes); commit(true); updateState(); return; }
            const r = getRange();
            const text = r ? r.toString() : '';
            if (!text) { flash(L.noSel); return; }
            exec('insertHTML', `<code>${esc(text)}</code>`); // esc() obligatoire (voir notes en tête de fichier)
        }
        function selectedBlocks() {
            const r = curRange();
            if (!r) return [];
            const list = Array.from(ed.querySelectorAll(BLOCK_SEL)).filter((el) => r.intersectsNode(el));
            const set = new Set(list);
            return list.filter((el) => !Array.from(el.querySelectorAll(BLOCK_SEL)).some((d) => set.has(d)));
        }
        function applyBlockStyle(prop, val) {
            if (source || !editable) return;
            restore();
            flushSnap();
            selectedBlocks().forEach((el) => {
                el.style[prop] = val;
                if (!el.getAttribute('style')) el.removeAttribute('style');
            });
            commit(true);
            updateState();
        }
        function toggleDir() {
            if (source || !editable) return;
            restore();
            flushSnap();
            const blocks = selectedBlocks();
            const rtl = blocks.length && blocks.every((b) => b.getAttribute('dir') === 'rtl');
            blocks.forEach((b) => { if (rtl) b.removeAttribute('dir'); else b.setAttribute('dir', 'rtl'); });
            commit(true);
            updateState();
        }
        function clearInRange(...props) {
            const r = curRange();
            if (!r) return;
            // Limité aux éléments stylés intersectant la sélection (évite de parcourir tout le document quand c'est possible)
            const root_ = r.commonAncestorContainer.nodeType === 1 ? r.commonAncestorContainer : r.commonAncestorContainer.parentElement;
            const scope = root_ && ed.contains(root_) ? root_ : ed;
            const list = Array.from(scope.querySelectorAll('[style]'));
            if (scope !== ed && scope.hasAttribute('style')) list.unshift(scope);
            list.forEach((el) => {
                if (!r.intersectsNode(el)) return;
                props.forEach((p) => el.style.removeProperty(p));
                if (!el.getAttribute('style')) el.removeAttribute('style');
            });
        }
        function applySize(v) {
            // La taille n'est mémorisée que le temps de la commande : exec() → commit() → convertFonts() la consomme immédiatement.
            restore();
            clearInRange('font-size');
            pendingSize = `${v}px`;
            try { exec('fontSize', '7'); } finally { pendingSize = null; }
        }
        function applyFont(v) {
            restore();
            clearInRange('font-family');
            exec('fontName', v);
        }
        const normColor = (c) => { const t = document.createElement('i'); t.style.color = c; return t.style.color; };
        function stripProp(prop, value) {
            const n = normColor(value);
            ed.querySelectorAll('[style]').forEach((el) => {
                if (el.style[prop] && normColor(el.style[prop]) === n) {
                    el.style[prop] = '';
                    if (!el.getAttribute('style')) el.removeAttribute('style');
                }
            });
            unwrapEmptySpans();
            commit(true);
        }
        // Couleurs « sentinelles » volontairement absentes de la palette (utilisées pour retirer une couleur)
        function applyColor(c) {
            if (c) exec('foreColor', c, true);
            else { exec('foreColor', '#010203', true); stripProp('color', '#010203'); }
        }
        function applyHighlight(c) {
            if (c) exec('hiliteColor', c, true);
            else { exec('hiliteColor', '#010204', true); stripProp('backgroundColor', '#010204'); }
        }
        function clearFormat() {
            exec('removeFormat');
            exec('unlink');
            restore();
            flushSnap();
            selectedBlocks().forEach((el) => { el.removeAttribute('style'); el.removeAttribute('dir'); });
            ed.querySelectorAll('span').forEach((s) => { if (curRange() && curRange().intersectsNode(s)) s.removeAttribute('style'); });
            unwrapEmptySpans();
            commit(true);
            updateState();
        }
        function toggleChecklist() {
            restore();
            flushSnap();
            let ul = closestIn('ul');
            if (ul && ul.hasAttribute('data-checklist')) {
                ul.removeAttribute('data-checklist');
                ul.querySelectorAll(':scope > li[data-checked]').forEach((li) => li.removeAttribute('data-checked'));
                commit(true);
                updateState();
                return;
            }
            if (!ul) { exec('insertUnorderedList'); ul = closestIn('ul'); }
            if (ul) { ul.setAttribute('data-checklist', ''); commit(true); } else { flash(L.listFail, true); commit(true); }
            updateState();
        }

        /* --- liens --- */
        async function linkDialog() {
            if (source || !editable) return;
            closePop();
            const a = closestIn('a');
            const r = curRange();
            const selText = r && !a ? r.toString() : '';
            const data = await Form.open({
                variant: a ? 'edit' : 'add', title: a ? L.editLink : L.link, confirmText: L.apply, zIndex: MODAL_Z,
                fields: [
                    { name: 'url', label: L.url, type: 'text', required: true, placeholder: 'https://', value: a ? a.getAttribute('href') : '', validate: (v) => (safeHref(normUrl(v)) ? undefined : L.badUrl) },
                    { name: 'text', label: L.linkText, type: 'text', value: a ? a.textContent : selText },
                    { name: 'title', label: L.linkTitle, type: 'text', value: a ? (a.getAttribute('title') || '') : '' },
                    { name: 'newTab', label: L.newTab, type: 'switch', value: a ? a.getAttribute('target') === '_blank' : false },
                ],
            });
            restore();
            if (!data) return;
            const url = normUrl(data.url);
            if (!safeHref(url)) { flash(L.badUrl, true); return; } // défense en profondeur (indépendante de validate)
            const fill = (el) => {
                el.setAttribute('href', url);
                if (data.title) el.setAttribute('title', data.title); else el.removeAttribute('title');
                if (data.newTab) { el.setAttribute('target', '_blank'); el.setAttribute('rel', 'noopener noreferrer'); } else { el.removeAttribute('target'); el.removeAttribute('rel'); }
            };
            if (a && ed.contains(a)) {
                flushSnap();
                fill(a);
                if (data.text && data.text !== a.textContent) a.textContent = data.text;
                commit(true);
                return;
            }
            const text = (data.text || '').trim();
            const rg = getRange();
            if (rg && !rg.collapsed && (!text || text === selText)) {
                const token = `#frt-${Date.now()}`;
                exec('createLink', token);
                ed.querySelectorAll(`a[href="${token}"]`).forEach(fill);
                commit(true);
            } else {
                const el = document.createElement('a');
                fill(el);
                el.textContent = text || url;
                exec('insertHTML', sanitize(el.outerHTML));
            }
        }
        const unlink = () => {
            restore();
            const a = closestIn('a');
            const r = getRange();
            if (a && r && r.collapsed) { flushSnap(); a.replaceWith(...a.childNodes); commit(true); } else exec('unlink');
            updateState();
        };

        /* --- images --- */
        function layoutImg(el, width, align) {
            el.style.width = width || '';
            el.style.height = width ? 'auto' : '';
            el.removeAttribute('width');
            el.removeAttribute('height');
            ['float', 'display', 'margin'].forEach((p) => { el.style[p] = ''; });
            if (align === 'left') { el.style.float = 'left'; el.style.margin = '0 1em 1em 0'; }
            else if (align === 'right') { el.style.float = 'right'; el.style.margin = '0 0 1em 1em'; }
            else if (align === 'center') { el.style.display = 'block'; el.style.margin = '0 auto'; }
            if (!el.getAttribute('style')) el.removeAttribute('style');
        }
        const alignOf = (el) => (el.style.float === 'left' ? 'left' : el.style.float === 'right' ? 'right' : el.style.display === 'block' ? 'center' : '');
        function readFile(file) {
            return new Promise((resolve, reject) => {
                const fr = new FileReader();
                fr.onload = () => resolve(String(fr.result));
                fr.onerror = reject;
                fr.readAsDataURL(file);
            });
        }
        async function fileToSrc(file) {
            if (!file || !/^image\/(?:png|jpeg|gif|webp|bmp|avif)$/i.test(file.type)) { flash(L.notImage, true); return null; }
            if (file.size > o.maxImageSize) {
                const limitLabel = o.maxImageSize >= 1048576
                    ? `${(o.maxImageSize / 1048576).toFixed(1).replace(/\.0$/, '')} Mo`
                    : `${Math.round(o.maxImageSize / 1000)} Ko`;
                flash(fmt(L.tooBig, limitLabel), true);
                return null;
            }
            try {
                const actualType = await sniffImage(file);
                if (!actualType || actualType !== file.type.toLowerCase()) { flash(L.notImage, true); return null; }
                if (typeof o.uploadImage === 'function') {
                    flash(L.uploading);
                    const res = await o.uploadImage(file);
                    const url = res && typeof res === 'object' ? res.url : res;
                    if (!url || !safeSrc(url)) throw new Error('url');
                    status.textContent = '';
                    return String(url);
                }
                return await readFile(file);
            } catch (e) { flash(L.uploadFail, true); return null; }
        }
        function insertImage(src, alt, width, align) {
            const el = document.createElement('img');
            el.setAttribute('src', src);
            el.setAttribute('alt', alt || '');
            el.setAttribute('loading', 'lazy');
            el.setAttribute('referrerpolicy', 'no-referrer');
            layoutImg(el, width, align);
            exec('insertHTML', sanitize(el.outerHTML));
        }
        async function insertImageFile(file) {
            const src = await fileToSrc(file);
            if (src) insertImage(src, '', '', '');
        }
        // Insertion séquentielle : l'ordre des fichiers est préservé quelle que soit la vitesse d'envoi
        async function insertImageFiles(files) {
            for (const f of files) {
                if (destroyed) return;
                await insertImageFile(f);
            }
        }
        async function imageDialog(target) {
            if (source || !editable) return;
            closePop();
            const tsrc = target ? target.getAttribute('src') || '' : '';
            const data = await Form.open({
                variant: target ? 'edit' : 'add', title: target ? L.imageProps : L.insertImage, confirmText: target ? L.apply : L.insert, size: 'lg', zIndex: MODAL_Z,
                fields: [
                    { name: 'src', label: L.imageUrl, type: 'text', placeholder: 'https://…', value: /^data:/i.test(tsrc) ? '' : tsrc, requiredIf: (v) => !target && !v.file, validate: (v) => (v && !safeSrc(normUrl(v)) ? L.badUrl : undefined) },
                    { name: 'file', label: L.imageFile, type: 'file', accept: 'image/*', requiredIf: false },
                    { name: 'alt', label: L.imageAlt, type: 'text', value: target ? target.getAttribute('alt') || '' : '' },
                    {
                        type: 'row',
                        fields: [
                            { name: 'width', label: L.imageWidth, type: 'select', value: target ? target.style.width : '', options: [{ value: '', label: L.wAuto }, { value: '25%', label: '25 %' }, { value: '50%', label: '50 %' }, { value: '75%', label: '75 %' }, { value: '100%', label: '100 %' }] },
                            { name: 'align', label: L.imageAlign, type: 'select', value: target ? alignOf(target) : '', options: [{ value: '', label: L.inline }, { value: 'left', label: L.floatLeft }, { value: 'center', label: L.centered }, { value: 'right', label: L.floatRight }] },
                        ],
                    },
                ],
            });
            restore();
            if (!data) return;
            let src = data.src ? normUrl(data.src) : '';
            if (src && !safeSrc(src)) { flash(L.badUrl, true); return; }
            if (data.file) { src = await fileToSrc(data.file); if (!src) return; }
            if (target && ed.contains(target)) {
                flushSnap();
                if (src) target.setAttribute('src', src);
                target.setAttribute('alt', data.alt || '');
                layoutImg(target, data.width, data.align);
                commit(true);
                placeImgUi();
            } else if (src) insertImage(src, data.alt, data.width, data.align);
        }
        function selectImage(el) {
            if (img && img !== el) img.removeAttribute('data-frt-sel');
            img = el;
            if (img) { img.setAttribute('data-frt-sel', ''); placeImgUi(); } else {
                imgBar.classList.add('hidden'); imgBar.classList.remove('flex'); handle.classList.add('hidden');
            }
        }
        function placeImgUi() {
            if (!img || !img.isConnected || !ed.contains(img)) { selectImage(null); return; }
            imgBar.classList.remove('hidden'); imgBar.classList.add('flex'); handle.classList.remove('hidden');
            const ir = img.getBoundingClientRect();
            const sr = scroller.getBoundingClientRect();
            const top = ir.top - sr.top + scroller.scrollTop;
            const left = ir.left - sr.left + scroller.scrollLeft;
            imgBar.style.top = `${top + 6}px`;
            imgBar.style.left = `${left + 6}px`;
            handle.style.top = `${ir.bottom - sr.top + scroller.scrollTop - 8}px`;
            handle.style.left = `${ir.right - sr.left + scroller.scrollLeft - 8}px`;
        }
        function imgAction(fn) {
            return () => {
                if (!img) return;
                flushSnap();
                fn(img);
                commit(true);
                placeImgUi();
            };
        }
        [
            [ICON.alignLeft, L.floatLeft, (i) => layoutImg(i, i.style.width, 'left')],
            [ICON.alignCenter, L.centered, (i) => layoutImg(i, i.style.width, 'center')],
            [ICON.alignRight, L.floatRight, (i) => layoutImg(i, i.style.width, 'right')],
            [ICON.alignJustify, L.inline, (i) => layoutImg(i, i.style.width, '')],
        ].forEach(([ic, t, fn]) => imgBar.appendChild(btn(t, ic, imgAction(fn), { always: true })));
        imgBar.appendChild(h('span', 'mx-0.5 h-5 w-px bg-gray-200 dark:bg-gray-600'));
        [['25%', '25%'], ['50%', '50%'], ['100%', '100%'], ['Auto', '']].forEach(([t, w]) => {
            imgBar.appendChild(btn(`${L.imageWidth} ${t}`, t, imgAction((i) => layoutImg(i, w, alignOf(i))), { text: true, always: true }));
        });
        imgBar.appendChild(h('span', 'mx-0.5 h-5 w-px bg-gray-200 dark:bg-gray-600'));
        imgBar.appendChild(btn(L.imageProps, 'Alt', () => { if (img) imageDialog(img); }, { text: true, always: true }));
        imgBar.appendChild(btn(L.removeImage, ICON.trash, () => {
            if (!img) return;
            flushSnap();
            const t = img;
            selectImage(null);
            t.remove();
            commit(true);
        }, { always: true }));
        handle.addEventListener('mousedown', (e) => {
            if (!img) return;
            e.preventDefault();
            const startX = e.clientX;
            const startW = img.getBoundingClientRect().width;
            // Éditeur caché (clientWidth = 0) : pas de plafond artificiel de 64 px
            const maxW = ed.clientWidth ? Math.max(64, ed.clientWidth - 32) : 4096;
            flushSnap();
            const move = (ev) => {
                if (!img) return;
                const w = Math.max(32, Math.min(maxW, startW + ev.clientX - startX));
                img.style.width = `${Math.round(w)}px`;
                img.style.height = 'auto';
                img.removeAttribute('width');
                img.removeAttribute('height');
                placeImgUi();
            };
            const stop = () => {
                document.removeEventListener('mousemove', move);
                document.removeEventListener('mouseup', up);
                dragCleanup = null;
            };
            const up = () => { stop(); commit(true); };
            dragCleanup = stop;
            document.addEventListener('mousemove', move);
            document.addEventListener('mouseup', up);
        });

        /* --- tableaux --- */
        function tableHtml(rows, cols, header) {
            const cell = (tag) => `<${tag}${tag === 'th' ? ' scope="col"' : ''}><br></${tag}>`;
            const tr = (tag) => `<tr>${Array.from({ length: cols }, () => cell(tag)).join('')}</tr>`;
            let s = '<table>';
            if (header) s += `<thead>${tr('th')}</thead>`;
            s += `<tbody>${Array.from({ length: header ? rows - 1 : rows }, () => tr('td')).join('')}</tbody></table><p><br></p>`;
            return s;
        }
        const tctx = () => {
            const cell = closestIn('td,th');
            if (!cell) return null;
            const table = cell.closest('table');
            return table && ed.contains(table) ? { cell, row: cell.parentElement, table } : null;
        };
        const cellsOf = (table) => Array.from(table.rows).flatMap((r) => Array.from(r.cells));
        function tableOp(fn) {
            if (source || !editable) return;
            restore();
            const c = tctx();
            if (!c) return;
            flushSnap();
            fn(c);
            commit(true);
            updateState();
        }
        const newCell = (tag) => Object.assign(document.createElement(tag), { innerHTML: '<br>' });
        function addRow(after) {
            tableOp(({ cell, row, table }) => {
                const inHead = row.parentElement.nodeName === 'THEAD';
                if (inHead && !after) { flash(L.rowAbove, true); return; }
                const n = Array.from(row.cells).reduce((t, c) => t + (c.colSpan || 1), 0);
                const tr = document.createElement('tr');
                for (let i = 0; i < n; i++) tr.appendChild(newCell('td'));
                if (inHead) {
                    let body = table.tBodies[0];
                    if (!body) { body = document.createElement('tbody'); table.appendChild(body); }
                    body.insertBefore(tr, body.firstChild);
                } else if (after) row.after(tr); else row.before(tr);
                placeCaret(tr.cells[Math.min(cell.cellIndex, tr.cells.length - 1)]);
            });
        }
        function addCol(after) {
            tableOp(({ cell, table }) => {
                const idx = cell.cellIndex;
                Array.from(table.rows).forEach((tr) => {
                    const ref = tr.cells[idx] || tr.cells[tr.cells.length - 1];
                    const nc = newCell(ref ? ref.nodeName.toLowerCase() : 'td');
                    if (nc.nodeName === 'TH') nc.setAttribute('scope', 'col');
                    if (!ref) tr.appendChild(nc); else if (after) ref.after(nc); else ref.before(nc);
                });
                placeCaret(table.rows[cell.parentElement.rowIndex].cells[idx + (after ? 1 : 0)] || cell);
            });
        }
        function removeTable(table) {
            const next = table.nextElementSibling || table.previousElementSibling;
            table.remove();
            ensureBlock();
            if (next && ed.contains(next)) placeCaret(next); else placeCaret(ed.firstElementChild || ed);
        }
        function delRow() {
            tableOp(({ cell, row, table }) => {
                if (table.rows.length <= 1) { removeTable(table); return; }
                const near = table.rows[row.rowIndex + 1] || table.rows[row.rowIndex - 1];
                const parent = row.parentElement;
                row.remove();
                if (parent.nodeName !== 'TABLE' && !parent.rows.length) parent.remove();
                placeCaret(near.cells[Math.min(cell.cellIndex, near.cells.length - 1)] || near);
            });
        }
        function delCol() {
            tableOp(({ cell, row, table }) => {
                if (row.cells.length <= 1) { removeTable(table); return; }
                const idx = cell.cellIndex;
                const ri = row.rowIndex;
                Array.from(table.rows).forEach((tr) => { if (tr.cells[idx]) tr.cells[idx].remove(); });
                const r = table.rows[ri];
                placeCaret(r.cells[Math.min(idx, r.cells.length - 1)]);
            });
        }
        function toggleHeaderRow() {
            tableOp(({ table }) => {
                const first = table.rows[0];
                if (!first) return;
                const toTh = first.parentElement.nodeName !== 'THEAD';
                const conv = (tag) => Array.from(first.cells).forEach((c) => {
                    const n = document.createElement(tag);
                    n.innerHTML = c.innerHTML;
                    Array.from(c.attributes).forEach((a) => n.setAttribute(a.name, a.value));
                    if (tag === 'th' && !n.hasAttribute('scope')) n.setAttribute('scope', 'col'); // accessibilité
                    if (tag === 'td') n.removeAttribute('scope');
                    c.replaceWith(n);
                });
                if (toTh) {
                    conv('th');
                    const head = document.createElement('thead');
                    table.insertBefore(head, table.firstChild);
                    head.appendChild(first);
                } else {
                    conv('td');
                    let body = table.tBodies[0];
                    if (!body) { body = document.createElement('tbody'); table.appendChild(body); }
                    const head = first.parentElement;
                    body.insertBefore(first, body.firstChild);
                    head.remove();
                }
            });
        }
        function cellColor(c) {
            tableOp(({ cell }) => {
                cell.style.backgroundColor = c || '';
                if (!cell.getAttribute('style')) cell.removeAttribute('style');
            });
        }
        function gotoCell(cell, dir) {
            const table = cell.closest('table');
            const cells = cellsOf(table);
            const i = cells.indexOf(cell) + dir;
            if (i < 0) return;
            if (i >= cells.length) { addRow(true); return; }
            placeCaret(cells[i]);
        }
        function tableGrid(pop) {
            noFocusSteal(pop);
            const R = 8;
            const C = 10;
            const label = h('p', 'mb-1.5 text-center text-xs font-medium text-gray-600 dark:text-gray-300', { text: '0 × 0' });
            const grid = h('div', 'grid gap-0.5', { role: 'grid' });
            grid.style.gridTemplateColumns = `repeat(${C}, 1.25rem)`;
            const cells = [];
            const paint = (r, c) => {
                label.textContent = `${r} × ${c}`;
                cells.forEach((b) => {
                    const on = b.__r <= r && b.__c <= c;
                    b.className = `h-5 w-5 rounded-sm border ${on ? 'border-blue-500 bg-blue-200 dark:border-blue-400 dark:bg-blue-500/40' : 'border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-900'}`;
                });
            };
            const wrap = h('label', 'mt-2 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300');
            const head = h('input', 'h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900', { type: 'checkbox' });
            head.checked = true;
            for (let r = 1; r <= R; r++) {
                for (let c = 1; c <= C; c++) {
                    const b = h('button', '', { type: 'button', 'aria-label': `${r} × ${c}` });
                    b.__r = r; b.__c = c;
                    b.addEventListener('mouseenter', () => paint(r, c));
                    b.addEventListener('focus', () => paint(r, c));
                    b.addEventListener('click', () => { closePop(); exec('insertHTML', tableHtml(r, c, head.checked)); });
                    cells.push(b);
                    grid.appendChild(b);
                }
            }
            wrap.append(head, h('span', '', { text: L.headerRow }));
            pop.append(label, grid, wrap);
            paint(0, 0);
        }

        /* --- caractères spéciaux --- */
        function symbolPop(pop) {
            noFocusSteal(pop);
            pop.style.width = '15rem';
            const grid = h('div', 'grid grid-cols-8 gap-0.5');
            (o.symbols || SYMBOLS).forEach((ch) => {
                const b = h('button', 'h-7 w-7 rounded text-sm transition hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:hover:bg-gray-700', { type: 'button', text: ch, title: ch });
                b.addEventListener('click', () => { closePop(); exec('insertText', ch); });
                grid.appendChild(b);
            });
            pop.appendChild(grid);
        }

        /* --- rechercher / remplacer --- */
        async function findDialog() {
            if (source || !editable) return;
            closePop();
            const r = curRange();
            const data = await Form.open({
                variant: 'edit', title: L.findTitle, confirmText: L.replace, zIndex: MODAL_Z,
                fields: [
                    { name: 'find', label: L.findLabel, type: 'text', required: true, value: r && !r.collapsed && r.toString().length < 80 ? r.toString() : '' },
                    { name: 'repl', label: L.replaceLabel, type: 'text' },
                    { name: 'matchCase', label: L.matchCase, type: 'checkbox', value: false },
                    { name: 'all', label: L.replaceAll, type: 'checkbox', value: true },
                ],
            });
            restore();
            if (!data || !data.find) return; // une chaîne vide remplacerait tous les caractères
            flushSnap();
            const re = new RegExp(data.find.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), data.matchCase ? 'g' : 'gi');
            const walker = document.createTreeWalker(ed, NodeFilter.SHOW_TEXT);
            const nodes = [];
            while (walker.nextNode()) nodes.push(walker.currentNode);
            let count = 0;
            nodes.forEach((n) => {
                if (!data.all && count) return;
                const next = n.nodeValue.replace(re, (m) => {
                    if (!data.all && count) return m;
                    count += 1;
                    return data.repl || '';
                });
                if (next !== n.nodeValue) n.nodeValue = next;
            });
            if (count) { commit(true); flash(fmt(L.replaced, count)); } else flash(L.notFound, true);
        }

        /* --- source, plein écran --- */
        function toggleSource(b) {
            closePop();
            selectImage(null);
            if (!source) {
                srcArea.value = formatSource(sanitize(rawHtml()));
                source = true;
            } else {
                source = false;
                const clean = sanitize(srcArea.value);
                flushSnap();
                ed.innerHTML = clean || '<p><br></p>';
                commit(true);
            }
            ed.classList.toggle('hidden', source);
            srcArea.classList.toggle('hidden', !source);
            bar.classList.toggle('frt-source', source);
            if (b) b.setAttribute('aria-pressed', String(source));
            refreshMeta();
            (source ? srcArea : ed).focus({ preventScroll: true });
        }
        const FS_ON = ['fixed', 'inset-0', 'rounded-none', 'h-full', 'bg-white', 'dark:bg-gray-900'];
        function toggleFull(b) {
            closePop();
            fullscreen = !fullscreen;
            if (fullscreen) {
                shell.style.minHeight = `${root.offsetHeight}px`; // réserve la place laissée vide par le déplacement de root
                addCls(root, FS_ON.join(' '));
                root.style.zIndex = String(FULL_Z);
                scroller.style.maxHeight = 'none';
                fsAdded = FS_ED.filter((c) => !ed.classList.contains(c));
                if (fsAdded.length) addCls(ed, fsAdded.join(' '));
                ed.style.minHeight = '70vh';
                document.body.appendChild(root); // évite qu'un ancêtre transformé/filtré casse « position: fixed »
            } else {
                rmCls(root, FS_ON.join(' '));
                root.style.zIndex = '';
                scroller.style.maxHeight = px(o.maxHeight);
                if (fsAdded.length) rmCls(ed, fsAdded.join(' ')); // ne retire que ce qui a été ajouté
                fsAdded = [];
                ed.style.minHeight = px(o.minHeight);
                shell.appendChild(root);
                shell.style.minHeight = '';
            }
            if (b) b.setAttribute('aria-pressed', String(fullscreen));
            requestAnimationFrame(() => { if (destroyed) return; if (!source) restore(); placeImgUi(); });
        }

        /* --- éléments de la barre d'outils --- */
        const tbtn = (name, key, content, run, opt = {}) => btn(L[name], content, run, Object.assign({ key }, opt));
        const ITEMS = {
            undo: () => tbtn('undo', 'Z', ICON.undo, undo),
            redo: () => tbtn('redo', 'Y', ICON.redo, redo),
            block: () => { blockSel = select(L.block, BLOCKS, setBlock); return blockSel; },
            font: () => {
                fontSel = select(L.font, [['', L.fontPh]].concat((o.fonts || FONTS).map((f) => [f.value, f.label])), applyFont);
                return fontSel;
            },
            size: () => {
                sizeSel = select(L.size, [['', L.sizePh]].concat((o.sizes || SIZES).map((n) => [String(n), String(n)])), applySize, 'w-16');
                return sizeSel;
            },
            bold: () => tbtn('bold', 'B', '<span class="font-bold">B</span>', () => exec('bold'), { state: () => qs('bold') }),
            italic: () => tbtn('italic', 'I', '<span class="italic">I</span>', () => exec('italic'), { state: () => qs('italic') }),
            underline: () => tbtn('underline', 'U', '<span class="underline">U</span>', () => exec('underline'), { state: () => qs('underline') }),
            strike: () => tbtn('strike', 'Shift+X', '<span class="line-through">S</span>', () => exec('strikeThrough'), { state: () => qs('strikeThrough') }),
            sub: () => tbtn('sub', ',', '<span>x<sub class="text-[0.6rem]">2</sub></span>', () => exec('subscript'), { state: () => qs('subscript') }),
            sup: () => tbtn('sup', '.', '<span>x<sup class="text-[0.6rem]">2</sup></span>', () => exec('superscript'), { state: () => qs('superscript') }),
            code: () => tbtn('code', null, '<span class="font-mono">&lt;/&gt;</span>', toggleCode, { state: () => !!closestIn('code') }),
            color: () => {
                const b = tbtn('color', null, '<span class="flex flex-col items-center leading-none"><span class="font-bold">A</span><span data-bar class="mt-0.5 h-1 w-4 rounded-sm bg-gray-800 dark:bg-gray-200"></span></span>', () => {
                    togglePop(b, (pop) => palette(pop, (c) => { applyColor(c); const bar_ = b.querySelector('[data-bar]'); if (bar_) bar_.style.background = c || ''; }, L.auto));
                }, { pop: true });
                return b;
            },
            highlight: () => {
                const b = tbtn('highlight', null, '<span class="flex flex-col items-center leading-none"><span class="font-bold">ab</span><span data-bar class="mt-0.5 h-1 w-4 rounded-sm bg-amber-300"></span></span>', () => {
                    togglePop(b, (pop) => palette(pop, (c) => { applyHighlight(c); const bar_ = b.querySelector('[data-bar]'); if (bar_) bar_.style.background = c || ''; }, L.auto));
                }, { pop: true });
                return b;
            },
            clear: () => tbtn('clear', '\\', ICON.clear, clearFormat),
            alignLeft: () => tbtn('alignLeft', 'Shift+L', ICON.alignLeft, () => exec('justifyLeft', null, true), { state: () => qs('justifyLeft') }),
            alignCenter: () => tbtn('alignCenter', 'Shift+E', ICON.alignCenter, () => exec('justifyCenter', null, true), { state: () => qs('justifyCenter') }),
            alignRight: () => tbtn('alignRight', 'Shift+R', ICON.alignRight, () => exec('justifyRight', null, true), { state: () => qs('justifyRight') }),
            alignJustify: () => tbtn('alignJustify', 'Shift+J', ICON.alignJustify, () => exec('justifyFull', null, true), { state: () => qs('justifyFull') }),
            lineHeight: () => {
                lhSel = select(L.lineHeight, [['', L.lhPh]].concat((o.lineHeights || LINE_HEIGHTS).map((n) => [n, n])), (v) => applyBlockStyle('lineHeight', v), 'w-16');
                return lhSel;
            },
            dir: () => tbtn('dir', null, '<span class="text-[0.65rem] font-bold">RTL</span>', toggleDir, { state: () => { const b = closestIn('[dir]'); return !!b && b.getAttribute('dir') === 'rtl'; } }),
            ul: () => tbtn('ul', 'Shift+8', ICON.ul, () => exec('insertUnorderedList'), { state: () => { const u = closestIn('ul'); return !!u && !u.hasAttribute('data-checklist'); } }),
            ol: () => tbtn('ol', 'Shift+7', ICON.ol, () => exec('insertOrderedList'), { state: () => !!closestIn('ol') }),
            check: () => tbtn('check', null, ICON.check, toggleChecklist, { state: () => { const u = closestIn('ul'); return !!u && u.hasAttribute('data-checklist'); } }),
            outdent: () => tbtn('outdent', null, ICON.outdent, () => exec('outdent', null, true)),
            indent: () => tbtn('indent', null, ICON.indent, () => exec('indent', null, true)),
            quote: () => tbtn('quote', null, ICON.quote, () => toggleQuote(), { state: () => !!closestIn('blockquote') }),
            codeblock: () => tbtn('codeblock', null, ICON.codeblock, () => toggleCodeBlock(), { state: () => !!closestIn('pre') }),
            hr: () => tbtn('hr', null, ICON.hr, () => exec('insertHorizontalRule')),
            link: () => tbtn('link', 'K', ICON.link, linkDialog, { state: () => !!closestIn('a') }),
            unlink: () => tbtn('unlink', null, ICON.unlink, unlink),
            image: () => tbtn('image', null, ICON.image, () => imageDialog(null)),
            table: () => {
                const b = tbtn('table', null, ICON.table, () => togglePop(b, (pop) => tableGrid(pop)), { pop: true });
                return b;
            },
            symbol: () => {
                const b = tbtn('symbol', null, '<span class="text-sm">Ω</span>', () => togglePop(b, symbolPop), { pop: true });
                return b;
            },
            find: () => tbtn('find', 'H', ICON.find, findDialog),
            source: () => tbtn('source', null, '<span class="font-mono">&lt;/&gt;</span>', (b) => toggleSource(b), { always: true, state: () => source }),
            fullscreen: () => tbtn('fullscreen', null, ICON.fullscreen, (b) => toggleFull(b), { always: true, state: () => fullscreen }),
        };
        // « source » et « fullscreen » gèrent eux-mêmes aria-pressed
        const SELF_PRESSED = new Set(['source', 'fullscreen']);

        if (o.toolbar !== false) {
            const list = Array.isArray(o.toolbar) ? o.toolbar : (PRESETS[o.toolbar] || PRESETS.full);
            list.forEach((name) => {
                if (name === '|') bar.appendChild(h('span', 'mx-1 h-5 w-px bg-gray-300 dark:bg-gray-600', { 'aria-hidden': 'true' }));
                else if (name === '>') bar.appendChild(h('span', 'ml-auto', { 'aria-hidden': 'true' }));
                else if (ITEMS[name]) {
                    const el = ITEMS[name]();
                    if (SELF_PRESSED.has(name)) { const i = toggles.findIndex(([x]) => x === el); if (i > -1) toggles.splice(i, 1); }
                    bar.appendChild(el);
                }
            });
            // barre contextuelle des tableaux
            const tb = (title, content, run, text) => tableBar.appendChild(btn(title, content, run, { text, cls: `${BTN} px-2 font-medium` }));
            tb(L.rowAbove, `↑ ${L.rowAbove}`, () => addRow(false), true);
            tb(L.rowBelow, `↓ ${L.rowBelow}`, () => addRow(true), true);
            tb(L.colLeft, `← ${L.colLeft}`, () => addCol(false), true);
            tb(L.colRight, `→ ${L.colRight}`, () => addCol(true), true);
            tableBar.appendChild(h('span', 'mx-1 h-5 w-px bg-gray-300 dark:bg-gray-600', { 'aria-hidden': 'true' }));
            tb(L.delRow, `✕ ${L.delRow}`, delRow, true);
            tb(L.delCol, `✕ ${L.delCol}`, delCol, true);
            tableBar.appendChild(h('span', 'mx-1 h-5 w-px bg-gray-300 dark:bg-gray-600', { 'aria-hidden': 'true' }));
            tb(L.toggleHeader, L.toggleHeader, toggleHeaderRow, true);
            const cc = btn(L.cellColor, L.cellColor, () => togglePop(cc, (pop) => palette(pop, cellColor, L.auto)), { text: true, pop: true, cls: `${BTN} px-2 font-medium` });
            tableBar.appendChild(cc);
            tb(L.delTable, `${L.delTable}`, () => tableOp(({ table }) => removeTable(table)), true);
        }

        /* --- état de la barre d'outils --- */
        const showTableBar = (on) => {
            tableBar.classList.toggle('hidden', !on);
            tableBar.classList.toggle('flex', on);
        };
        function updateState() {
            if (!editable || source) return;
            if (!getRange()) {
                // Sélection hors de l'éditeur (et focus hors du composant) : la barre des tableaux ne doit pas rester affichée
                if (!root.contains(document.activeElement)) showTableBar(false);
                return;
            }
            toggles.forEach(([b, fn]) => b.setAttribute('aria-pressed', String(!!fn())));
            if (blockSel) {
                const t = ['blockquote', 'pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'].find((x) => closestIn(x));
                blockSel.value = t || 'p';
            }
            const r = getRange();
            let el = r && r.startContainer;
            if (el && el.nodeType === 3) el = el.parentElement;
            if (el && (fontSel || sizeSel)) {
                const cs = getComputedStyle(el);
                if (fontSel) {
                    const fam = cs.fontFamily.split(',')[0].replace(/["']/g, '').trim().toLowerCase();
                    const hit = Array.from(fontSel.options).find((op) => op.value && op.value.split(',')[0].replace(/["']/g, '').trim().toLowerCase() === fam);
                    fontSel.value = hit ? hit.value : '';
                }
                if (sizeSel) {
                    const n = String(Math.round(parseFloat(cs.fontSize)));
                    sizeSel.value = Array.from(sizeSel.options).some((op) => op.value === n) ? n : '';
                }
            }
            if (lhSel) lhSel.value = '';
            showTableBar(!!tctx());
        }

        /* --- raccourcis markdown --- */
        function textBeforeCaret(block) {
            const r = getRange();
            const pre = document.createRange();
            pre.selectNodeContents(block);
            pre.setEnd(r.startContainer, r.startOffset);
            return pre;
        }
        function eatPrefix(block, range) {
            range.deleteContents();
            if (!block.firstChild) block.appendChild(document.createElement('br'));
            const nr = document.createRange();
            nr.setStart(block, 0);
            nr.collapse(true);
            const s = sel();
            s.removeAllRanges();
            s.addRange(nr);
            saved = nr.cloneRange();
        }
        function mdShortcut(e, onEnter) {
            const r = getRange();
            if (!r || !r.collapsed) return false;
            const block = closestIn('p,div');
            if (!block || block.parentElement !== ed) return false;
            const pre = textBeforeCaret(block);
            const t = pre.toString();
            let run = null;
            let m;
            if (onEnter) {
                if (t === '---' && block.textContent === '---') run = () => exec('insertHorizontalRule');
            } else if ((m = /^(#{1,6})$/.exec(t))) run = () => exec('formatBlock', `<h${m[1].length}>`);
            else if (/^[-*+]$/.test(t)) run = () => exec('insertUnorderedList');
            else if (/^\d+[.)]$/.test(t)) run = () => exec('insertOrderedList');
            else if (t === '>') run = () => exec('formatBlock', '<blockquote>');
            else if (/^\[ ?\]$/.test(t)) run = toggleChecklist;
            else if (t === '```') run = () => exec('formatBlock', '<pre>');
            if (!run) return false;
            e.preventDefault();
            flushSnap();
            eatPrefix(block, pre);
            run();
            return true;
        }

        /* --- évènements de l'éditeur --- */
        ed.addEventListener('input', (e) => {
            if (e.inputType === 'insertParagraph') {
                const li = closestIn('li');
                if (li && li.getAttribute('data-checked') === 'true' && li.parentElement.hasAttribute('data-checklist')) li.removeAttribute('data-checked');
            }
            if (img) selectImage(null);
            commit(false);
        });
        ed.addEventListener('beforeinput', (e) => {
            if (e.inputType === 'historyUndo') { e.preventDefault(); undo(); }
            else if (e.inputType === 'historyRedo') { e.preventDefault(); redo(); }
        });
        ed.addEventListener('focus', () => {
            try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* ignoré */ }
        });
        ed.addEventListener('click', (e) => {
            const t = e.target;
            if (t.nodeName === 'IMG') {
                const r = document.createRange();
                r.selectNode(t);
                sel().removeAllRanges();
                sel().addRange(r);
                selectImage(t);
            } else if (img) selectImage(null);
            const li = t.nodeName === 'LI' ? t : null;
            if (li && li.parentElement && li.parentElement.hasAttribute('data-checklist') && e.clientX - li.getBoundingClientRect().left < 28) {
                e.preventDefault();
                flushSnap();
                if (li.getAttribute('data-checked') === 'true') li.removeAttribute('data-checked'); else li.setAttribute('data-checked', 'true');
                commit(true);
                return;
            }
            const a = t.closest && t.closest('a');
            if (a && (e.ctrlKey || e.metaKey) && safeHref(a.getAttribute('href'))) window.open(a.href, '_blank', 'noopener');
        });
        ed.addEventListener('keydown', (e) => {
            if (e.isComposing || !editable) return;
            const mod = e.ctrlKey || e.metaKey;
            if (img && (e.key === 'Delete' || e.key === 'Backspace')) {
                e.preventDefault();
                flushSnap();
                const t = img;
                selectImage(null);
                t.remove();
                commit(true);
                return;
            }
            if (mod && !e.altKey) {
                const k = e.key.toLowerCase();
                const done = () => { e.preventDefault(); e.stopPropagation(); };
                if (k === 'z' && !e.shiftKey) { done(); undo(); return; }
                if (k === 'y' || (k === 'z' && e.shiftKey)) { done(); redo(); return; }
                if (k === 'k') { done(); linkDialog(); return; }
                if (k === 'h') { done(); findDialog(); return; }
                if (k === '\\') { done(); clearFormat(); return; }
                if (k === ',') { done(); exec('subscript'); return; }
                if (k === '.') { done(); exec('superscript'); return; }
                if (e.shiftKey) {
                    const byCode = { Digit7: () => exec('insertOrderedList'), Digit8: () => exec('insertUnorderedList') };
                    const byKey = { x: () => exec('strikeThrough'), l: () => exec('justifyLeft', null, true), e: () => exec('justifyCenter', null, true), r: () => exec('justifyRight', null, true), j: () => exec('justifyFull', null, true) };
                    const fn = byCode[e.code] || byKey[k];
                    if (fn) { done(); fn(); return; }
                }
            }
            if (mod && e.altKey && /^Digit[0-6]$/.test(e.code)) {
                e.preventDefault();
                setBlock(e.code === 'Digit0' ? 'p' : `h${e.code.slice(5)}`);
                return;
            }
            if (e.key === 'Tab' && !mod && !e.altKey) {
                const cell = closestIn('td,th');
                if (cell) { e.preventDefault(); e.stopPropagation(); gotoCell(cell, e.shiftKey ? -1 : 1); return; }
                if (closestIn('li')) { e.preventDefault(); e.stopPropagation(); exec(e.shiftKey ? 'outdent' : 'indent', null, true); return; }
            }
            if (o.markdown && !mod) {
                if (e.key === ' ' && mdShortcut(e, false)) return;
                if (e.key === 'Enter' && !e.shiftKey && mdShortcut(e, true)) return;
            }
        });
        ed.addEventListener('paste', (e) => {
            if (!editable) return;
            const cd = e.clipboardData;
            if (!cd) return;
            const files = imageFilesOf(cd); // files, puis items (Safari)
            const html = cd.getData('text/html');
            const text = cd.getData('text/plain');
            e.preventDefault();
            if (files.length && !html) { insertImageFiles(files); return; }
            if (html && !o.pastePlain) { exec('insertHTML', sanitize(html)); return; }
            if (text) exec('insertHTML', esc(text).replace(/\r?\n/g, '<br>'));
        });
        ed.addEventListener('dragstart', () => { internalDrag = true; });
        ed.addEventListener('dragend', () => { internalDrag = false; });
        ed.addEventListener('dragover', (e) => { if (editable) e.preventDefault(); });
        ed.addEventListener('drop', (e) => {
            if (!editable) { e.preventDefault(); return; }
            if (internalDrag) { internalDrag = false; setTimeout(() => commit(true), 0); return; }
            e.preventDefault();
            let rg = null;
            if (document.caretRangeFromPoint) rg = document.caretRangeFromPoint(e.clientX, e.clientY);
            else if (document.caretPositionFromPoint) {
                const p = document.caretPositionFromPoint(e.clientX, e.clientY);
                if (p) { rg = document.createRange(); rg.setStart(p.offsetNode, p.offset); rg.collapse(true); }
            }
            if (rg && ed.contains(rg.startContainer)) { const s = sel(); s.removeAllRanges(); s.addRange(rg); saved = rg.cloneRange(); }
            const dt = e.dataTransfer;
            const files = imageFilesOf(dt);
            if (files.length) { insertImageFiles(files); return; }
            const html = dt.getData('text/html');
            const text = dt.getData('text/plain');
            if (html && !o.pastePlain) exec('insertHTML', sanitize(html));
            else if (text) exec('insertHTML', esc(text).replace(/\r?\n/g, '<br>'));
        });
        srcArea.addEventListener('input', () => { cache = null; refreshMeta(); changed(); });

        // Empêche le formulaire parent de réagir (Entrée = soumission, Échap = fermeture) pendant l'édition
        root.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !(e.ctrlKey || e.metaKey)) e.stopPropagation();
            if (e.key === 'Escape') {
                if (openPop) { e.preventDefault(); e.stopPropagation(); const b = openPop.btn; closePop(); b.focus({ preventScroll: true }); }
                else if (fullscreen) { e.preventDefault(); e.stopPropagation(); toggleFull(); }
            }
            if (fullscreen && e.key === 'Tab') e.stopPropagation();
        });
        // Le focus quitte complètement le composant : on masque la barre contextuelle des tableaux
        root.addEventListener('focusout', (e) => {
            if (!e.relatedTarget || !root.contains(e.relatedTarget)) { if (!openPop) showTableBar(false); }
        });
        scroller.addEventListener('mousedown', () => { closePop(); });

        /* --- cycle de vie --- */
        const onSelChange = () => {
            const r = getRange();
            if (!r) return;
            saved = r.cloneRange();
            updateState();
        };
        document.addEventListener('selectionchange', onSelChange);
        const onResize = () => { if (img) placeImgUi(); };
        window.addEventListener('resize', onResize);

        // Libère tout ce qui est attaché hors du composant. Idempotent ; appelé par le « gc » ci-dessous ou explicitement (Form).
        let gc = null;
        let obs = null;
        function destroy() {
            if (destroyed) return;
            destroyed = true;
            clearInterval(gc);
            clearTimeout(hist.timer);
            clearTimeout(flashTimer);
            closePop();
            if (dragCleanup) dragCleanup();
            if (obs) obs.disconnect();
            document.removeEventListener('selectionchange', onSelChange);
            window.removeEventListener('resize', onResize);
            if (root.parentNode === document.body) root.remove(); // plein écran orphelin après fermeture du formulaire
        }
        // Surveille la déconnexion du composant. Un éditeur jamais attaché est libéré après ~3 s (plus de timer éternel).
        gc = setInterval(() => {
            if (destroyed) { clearInterval(gc); return; }
            if (shell.isConnected) { seen = true; idleTicks = 0; return; }
            if (!seen && ++idleTicks < 6) return;
            destroy();
        }, 500);

        function setEditable(on) {
            if (destroyed) return;
            if (!on && fullscreen) toggleFull(); // jamais de plein écran sur un éditeur désactivé
            editable = on;
            ed.setAttribute('contenteditable', on ? 'true' : 'false');
            ed.setAttribute('aria-readonly', on ? 'false' : 'true');
            srcArea.readOnly = !on;
            if (HAS_INERT) { bar.inert = !on; tableBar.inert = !on; } else {
                // Navigateurs sans « inert » (Safari < 15.5) : on neutralise les contrôles à la main
                [bar, tableBar].forEach((c) => {
                    c.style.pointerEvents = on ? '' : 'none';
                    c.querySelectorAll('button,select').forEach((x) => { x.tabIndex = on ? 0 : -1; x.setAttribute('aria-disabled', String(!on)); });
                });
            }
            bar.classList.toggle('opacity-60', !on);
            if (!on) { closePop(); selectImage(null); } else updateState();
        }
        // Form désactive tous les <button> du champ (lecture seule, champ désactivé) : on suit l'état de la sentinelle
        obs = new MutationObserver(() => setEditable(!sentinel.disabled));
        obs.observe(sentinel, { attributes: true, attributeFilter: ['disabled'] });

        if (o.widen) {
            requestAnimationFrame(() => {
                if (destroyed) return;
                const dlg = shell.closest('[role="dialog"]');
                if (dlg && dlg.classList.contains('max-w-md')) swapCls(dlg, 'max-w-md', 'max-w-4xl');
            });
        }

        setValue(field.value);

        return {
            el: shell,
            input: ed,
            getValue,
            setValue,
            destroy,
            onError: (e) => swapBorder(root, e, BOX_OK, BOX_ERR),
        };
    }

    /* ==========================================================
     * Enregistrement dans Form
     * ========================================================== */
    Form.register('richtext', {
        defaults: { fullWidth: true },
        isEmpty: (v) => v === '' || v === null || v === undefined,
        render: createEditor,
        validate(v, all, field) {
            const n = textOf(v).length;
            if (field.minLength && n < field.minLength) return L.tooShort(field.minLength);
            if (field.maxLength && n > field.maxLength) return L.tooLong(field.maxLength);
            return undefined;
        },
    });

    Form.richtext = {
        version: '1.1.0',
        sanitize,
        textOf,
        configure({ labels, defaults, fonts, colors } = {}) {
            if (labels) Object.assign(L, labels);
            if (defaults) Object.assign(DEFAULTS, defaults);
            if (fonts) DEFAULTS.fonts = fonts;
            if (colors) DEFAULTS.colors = colors;
            return Form.richtext;
        },
    };
})(typeof window !== 'undefined' ? window : globalThis);