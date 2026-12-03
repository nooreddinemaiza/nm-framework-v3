document.addEventListener('alpine:init', () => {
    const xmlEscape = (value) => String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&apos;');

    Alpine.store('seoFiles', {
        files: [],
        availableFiles: [],
        csrfToken: '',
        editorOpen: false,
        deleteOpen: false,
        restoreOpen: false,
        submitting: false,
        loadingContent: false,
        error: '',
        pendingFile: null,
        directMode: false,
        editorType: '',
        rows: [],
        form: { mode: 'create', filename: '', content: '', generated: false },

        initialize(element) {
            this.files = JSON.parse(element.dataset.files || '[]');
            this.availableFiles = JSON.parse(element.dataset.availableFiles || '[]');
            this.csrfToken = element.dataset.csrf || '';
        },

        fileType(filename) {
            if (filename === 'sitemap.xml') return 'sitemap';
            if (filename === 'sitemap-index.xml') return 'sitemap-index';
            if (filename === 'robots.txt') return 'robots';
            if (filename === 'ads.txt') return 'ads';
            if (filename === 'security.txt') return 'security';
            if (filename === 'humans.txt') return 'humans';
            if (filename === 'manifest.webmanifest') return 'manifest';
            return 'text';
        },

        async openCreate() {
            if (this.availableFiles.length === 0) return;
            this.error = '';
            this.directMode = false;
            this.form = {
                mode: 'create',
                filename: this.availableFiles[0],
                content: '',
                generated: false,
            };
            this.rows = [];
            this.editorType = this.fileType(this.form.filename);
            this.editorOpen = true;
        },

        selectCreateFile(filename) {
            this.form.filename = filename;
            this.editorType = this.fileType(filename);
            this.form.content = '';
            this.rows = [];
            this.error = '';
        },

        async openEdit(file) {
            this.error = '';
            this.loadingContent = true;
            this.directMode = false;
            this.form = {
                mode: 'edit',
                filename: file.name,
                content: '',
                generated: Boolean(file.generated),
            };
            this.editorType = this.fileType(file.name);
            this.editorOpen = true;
            try {
                const result = await api.get('/dashboard/settings/seo-files/content', {
                    params: { filename: file.name },
                    toast: false,
                });
                if (!result.success) throw new Error(result.message || 'Impossible de charger le fichier.');
                this.form.content = result.data.content || '';
                this.parseRows();
            } catch (error) {
                this.directMode = true;
                this.error = error.message || 'Impossible de charger le fichier.';
            } finally {
                this.loadingContent = false;
            }
        },

        parseRows() {
            const content = this.form.content;
            this.error = '';

            if (content.trim() === '') {
                this.rows = [];
                return true;
            }

            if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') {
                const document = new DOMParser().parseFromString(content, 'application/xml');
                if (document.querySelector('parsererror')) {
                    this.error = 'Le XML ne peut pas être présenté en tableau. Utilisez l’édition directe pour conserver ou corriger son contenu.';
                    this.directMode = true;
                    return false;
                }
                const isIndex = this.editorType === 'sitemap-index';
                const expectedRoot = isIndex ? 'sitemapindex' : 'urlset';
                if (document.documentElement?.localName !== expectedRoot) {
                    this.error = `Le document XML doit avoir une racine <${expectedRoot}>. Passez en édition directe pour le modifier.`;
                    this.directMode = true;
                    return false;
                }
                const entryName = isIndex ? 'sitemap' : 'url';
                const entries = Array.from(document.documentElement.children);
                if (entries.some((entry) => entry.localName !== entryName)) {
                    this.error = 'Le XML contient des éléments non pris en charge par le tableau. Utilisez l’édition directe.';
                    this.directMode = true;
                    return false;
                }
                const allowed = isIndex ? ['loc', 'lastmod'] : ['loc', 'lastmod', 'changefreq', 'priority'];
                const rows = [];
                for (const entry of entries) {
                    const children = Array.from(entry.children);
                    if (children.some((child) => !allowed.includes(child.localName))) {
                        this.error = 'Une entrée XML contient des champs non pris en charge. Utilisez l’édition directe.';
                        this.directMode = true;
                        return false;
                    }
                    const value = (name) => children.find((child) => child.localName === name)?.textContent?.trim() || '';
                    rows.push({
                        location: value('loc'),
                        lastmod: value('lastmod'),
                        changefreq: value('changefreq'),
                        priority: value('priority'),
                    });
                }
                this.rows = rows;
                return true;
            }

            if (this.editorType === 'manifest') {
                try {
                    const manifest = JSON.parse(content || '{}');
                    if (!manifest || Array.isArray(manifest) || typeof manifest !== 'object') {
                        throw new Error('Le manifeste doit être un objet JSON.');
                    }
                    this.rows = Object.entries(manifest).map(([key, value]) => ({
                        key,
                        value: JSON.stringify(value, null, 2),
                    }));
                    return true;
                } catch {
                    this.error = 'Le manifeste JSON est invalide. Utilisez l’édition directe pour le corriger.';
                    this.directMode = true;
                    return false;
                }
            }

            const lines = content.split(/\r?\n/);
            if (lines.length > 1 && lines[lines.length - 1] === '') lines.pop();
            this.rows = lines.map((line) => this.parseLine(line));
            return true;
        },

        parseLine(line) {
            if (line.trim() === '') return { kind: 'blank', text: '' };
            if (line.trimStart().startsWith('#')) return { kind: 'comment', text: line };

            if (this.editorType === 'robots') {
                const separator = line.indexOf(':');
                return separator < 0
                    ? { kind: 'raw', text: line }
                    : { kind: 'directive', name: line.slice(0, separator).trim(), value: line.slice(separator + 1).trim() };
            }
            if (this.editorType === 'ads') {
                const fields = line.split(',').map((field) => field.trim());
                return fields.length < 3 || fields.length > 4
                    ? { kind: 'raw', text: line }
                    : { kind: 'record', domain: fields[0], publisherId: fields[1], relationship: fields[2], certification: fields[3] || '' };
            }
            if (this.editorType === 'security') {
                const separator = line.indexOf(':');
                return separator < 1
                    ? { kind: 'raw', text: line }
                    : { kind: 'field', name: line.slice(0, separator).trim(), value: line.slice(separator + 1).trim() };
            }
            return { kind: 'line', text: line };
        },

        serializeRows(rows = this.rows) {
            if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') {
                const isIndex = this.editorType === 'sitemap-index';
                const root = isIndex ? 'sitemapindex' : 'urlset';
                const entry = isIndex ? 'sitemap' : 'url';
                const items = rows.map((row) => {
                    const parts = [`<loc>${xmlEscape(row.location)}</loc>`];
                    if (row.lastmod) parts.push(`<lastmod>${xmlEscape(row.lastmod)}</lastmod>`);
                    if (!isIndex && row.changefreq) parts.push(`<changefreq>${xmlEscape(row.changefreq)}</changefreq>`);
                    if (!isIndex && row.priority) parts.push(`<priority>${xmlEscape(row.priority)}</priority>`);
                    return `  <${entry}>${parts.join('')}</${entry}>`;
                });
                return `<?xml version="1.0" encoding="UTF-8"?>\n<${root} xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${items.join('\n')}\n</${root}>\n`;
            }
            if (this.editorType === 'manifest') {
                const manifest = Object.create(null);
                for (const row of rows) {
                    if (Object.prototype.hasOwnProperty.call(manifest, row.key)) {
                        throw new Error(`La propriété « ${row.key} » est présente plusieurs fois.`);
                    }
                    let value;
                    try {
                        value = JSON.parse(row.value);
                    } catch {
                        throw new Error(`La valeur JSON de « ${row.key} » est invalide.`);
                    }
                    manifest[row.key] = value;
                }
                return `${JSON.stringify(manifest, null, 2)}\n`;
            }
            return rows.map((row) => {
                if (row.kind === 'blank') return '';
                if (row.kind === 'comment' || row.kind === 'raw' || row.kind === 'line') return row.text;
                if (row.kind === 'directive') return `${row.name}: ${row.value}`;
                if (row.kind === 'field') return `${row.name}: ${row.value}`;
                if (row.kind === 'record') {
                    return [row.domain, row.publisherId, row.relationship, row.certification]
                        .filter((value, index) => index < 3 || value)
                        .join(', ');
                }
                return '';
            }).join('\n') + (rows.length ? '\n' : '');
        },

        rowLabel(row) {
            if (row.kind === 'comment') return 'Commentaire';
            if (row.kind === 'blank') return 'Ligne vide';
            if (row.kind === 'raw') return 'Texte libre';
            if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') return row.location;
            if (this.editorType === 'robots') return row.name;
            if (this.editorType === 'ads') return row.domain;
            if (this.editorType === 'security') return row.name;
            if (this.editorType === 'manifest') return row.key;
            return row.text;
        },

        rowValue(row) {
            if (row.kind === 'comment' || row.kind === 'raw' || row.kind === 'line') return row.text;
            if (row.kind === 'blank') return '—';
            if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') {
                return [row.lastmod, row.changefreq, row.priority].filter(Boolean).join(' · ') || '—';
            }
            if (this.editorType === 'robots' || this.editorType === 'security') return row.value || '—';
            if (this.editorType === 'ads') return [row.publisherId, row.relationship, row.certification].filter(Boolean).join(' · ');
            if (this.editorType === 'manifest') return row.value;
            return '';
        },

        typeLabel() {
            return ({
                sitemap: 'URLs du sitemap',
                'sitemap-index': 'Sitemaps référencés',
                robots: 'Directives robots.txt',
                ads: 'Déclarations ads.txt',
                security: 'Contacts et politiques security.txt',
                humans: 'Lignes humans.txt',
                manifest: 'Propriétés du manifeste',
                text: 'Lignes du fichier',
            })[this.editorType] || 'Contenu';
        },

        typeDescription() {
            return ({
                sitemap: 'Gérez chaque URL et ses métadonnées sans modifier le XML à la main.',
                'sitemap-index': 'Gérez les sitemaps référencés et leur date de modification.',
                robots: 'Ajoutez et modifiez les directives d’exploration une par une.',
                ads: 'Gérez les enregistrements ads.txt avec leurs quatre champs normalisés.',
                security: 'Gérez les directives security.txt et leurs valeurs.',
                humans: 'Chaque ligne du fichier peut être modifiée indépendamment.',
                manifest: 'Gérez les propriétés JSON du manifeste, y compris les valeurs imbriquées.',
                text: 'Gérez les lignes du fichier indépendamment.',
            })[this.editorType] || '';
        },

        rowFields(row = null) {
            const isEdit = row !== null;
            if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') {
                const fields = [
                    { name: 'location', label: this.editorType === 'sitemap-index' ? 'URL du sitemap' : 'URL publique', type: 'url', required: true, value: row?.location || '', hint: 'URL absolue en HTTPS.' },
                    { name: 'lastmod', label: 'Dernière modification', type: 'text', value: row?.lastmod || '', placeholder: '2026-11-12 ou 2026-11-12T10:30:00+00:00', hint: 'Format ISO 8601 (facultatif).' },
                ];
                if (this.editorType === 'sitemap') {
                    fields.push(
                        { name: 'changefreq', label: 'Fréquence', type: 'select', value: row?.changefreq || '', options: ['', 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'] },
                        { name: 'priority', label: 'Priorité', type: 'number', min: 0, max: 1, step: 0.1, value: row?.priority || '' },
                    );
                }
                return fields;
            }
            if (this.editorType === 'robots') {
                if (row && row.kind !== 'directive') {
                    return [{ name: 'text', label: 'Ligne', type: 'text', value: row.text || '', hint: 'Les commentaires commencent par #.' }];
                }
                return [
                    { name: 'name', label: 'Directive', type: 'select', required: true, value: row?.name || 'Disallow', options: ['User-agent', 'Allow', 'Disallow', 'Sitemap', 'Crawl-delay', 'Host'] },
                    { name: 'value', label: 'Valeur', type: 'text', required: true, value: row?.value || '', placeholder: 'Ex. /private/ ou *' },
                ];
            }
            if (this.editorType === 'ads') {
                if (row && row.kind !== 'record') return [{ name: 'text', label: 'Ligne', type: 'text', value: row.text || '' }];
                return [
                    { name: 'domain', label: 'Domaine du vendeur', type: 'text', required: true, value: row?.domain || '', placeholder: 'example.com' },
                    { name: 'publisherId', label: 'Identifiant éditeur', type: 'text', required: true, value: row?.publisherId || '' },
                    { name: 'relationship', label: 'Relation', type: 'select', required: true, value: row?.relationship || 'DIRECT', options: ['DIRECT', 'RESELLER'] },
                    { name: 'certification', label: 'ID de certification', type: 'text', value: row?.certification || '', hint: 'Facultatif.' },
                ];
            }
            if (this.editorType === 'security') {
                if (row && row.kind !== 'field') return [{ name: 'text', label: 'Ligne', type: 'text', value: row.text || '' }];
                return [
                    { name: 'name', label: 'Directive', type: 'text', required: true, value: row?.name || '', placeholder: 'Contact, Expires, Policy…' },
                    { name: 'value', label: 'Valeur', type: 'text', required: true, value: row?.value || '', placeholder: 'mailto:security@example.com' },
                ];
            }
            if (this.editorType === 'manifest') {
                return [
                    { name: 'key', label: 'Propriété', type: 'text', required: true, value: row?.key || '', placeholder: 'name, icons, start_url…' },
                    { name: 'value', label: 'Valeur JSON', type: 'textarea', rows: 6, required: true, value: row?.value || '""', hint: 'Valeur JSON valide : chaîne, nombre, booléen, tableau ou objet.' },
                ];
            }
            return [{ name: 'text', label: 'Ligne', type: 'text', required: true, value: row?.text || '' }];
        },

        async openRowForm(index = null) {
            if (this.submitting || this.loadingContent) return;
            if (!window.Form) {
                this.error = 'Le formulaire interactif est indisponible. Rechargez la page et réessayez.';
                return;
            }
            const current = index === null ? null : this.rows[index];
            const values = current
                ? (current.kind === 'comment' || current.kind === 'blank' || current.kind === 'raw' || current.kind === 'line'
                    ? { text: current.text || '' }
                    : { ...current })
                : {};
            const submitLabel = current ? 'Modifier la ligne' : 'Ajouter la ligne';
            const onSubmit = async (data, { close, setError }) => {
                try {
                    let nextRow;
                    if (this.editorType === 'sitemap' || this.editorType === 'sitemap-index') {
                        this.assertSingleLine(data.location, 'L’URL');
                        this.assertSingleLine(data.lastmod, 'La date de modification');
                        nextRow = { ...data };
                    } else if (this.editorType === 'manifest') {
                        if (!data.key.trim()) throw new Error('Le nom de propriété est obligatoire.');
                        this.assertSingleLine(data.key, 'Le nom de propriété');
                        JSON.parse(data.value);
                        nextRow = { key: data.key.trim(), value: data.value };
                    } else if (this.editorType === 'robots') {
                        this.assertSingleLine(data.text, 'La ligne');
                        this.assertSingleLine(data.value, 'La valeur');
                        nextRow = current && current.kind !== 'directive'
                            ? { kind: current.kind === 'raw' ? 'raw' : (data.text.trim() ? 'comment' : 'blank'), text: data.text }
                            : { kind: 'directive', name: data.name.trim(), value: data.value.trim() };
                    } else if (this.editorType === 'ads') {
                        this.assertSingleLine(data.text, 'La ligne');
                        for (const [field, label] of [['domain', 'Le domaine'], ['publisherId', 'L’identifiant éditeur'], ['certification', 'L’identifiant de certification']]) {
                            this.assertSingleLine(data[field], label);
                            if (String(data[field] || '').includes(',')) throw new Error(`${label} ne peut pas contenir de virgule.`);
                        }
                        nextRow = current && current.kind !== 'record'
                            ? { kind: current.kind === 'raw' ? 'raw' : (data.text.trim() ? 'comment' : 'blank'), text: data.text }
                            : { kind: 'record', domain: data.domain.trim(), publisherId: data.publisherId.trim(), relationship: data.relationship, certification: data.certification.trim() };
                    } else if (this.editorType === 'security') {
                        this.assertSingleLine(data.text, 'La ligne');
                        this.assertSingleLine(data.name, 'La directive');
                        this.assertSingleLine(data.value, 'La valeur');
                        if (String(data.name || '').includes(':')) throw new Error('La directive ne peut pas contenir de deux-points.');
                        nextRow = current && current.kind !== 'field'
                            ? { kind: current.kind === 'raw' ? 'raw' : (data.text.trim() ? 'comment' : 'blank'), text: data.text }
                            : { kind: 'field', name: data.name.trim(), value: data.value.trim() };
                    } else {
                        this.assertSingleLine(data.text, 'La ligne');
                        nextRow = { kind: 'line', text: data.text };
                    }

                    const rows = [...this.rows];
                    if (index === null) rows.push(nextRow);
                    else rows[index] = nextRow;
                    await this.saveRows(rows);
                    close();
                } catch (error) {
                    setError(error.message || `Impossible de ${current ? 'modifier' : 'créer'} cette ligne.`);
                }
            };

            const config = {
                title: `${current ? 'Modifier' : 'Ajouter'} — ${this.typeLabel()}`,
                fields: this.rowFields(current),
                values,
                size: 'lg',
                confirmText: submitLabel,
                cancelText: 'Annuler',
                persistent: true,
                onSubmit,
            };
            if (current) await Form.edit(config);
            else await Form.add(config);
        },

        assertSingleLine(value, label) {
            if (typeof value === 'string' && /[\r\n\0]/.test(value)) {
                throw new Error(`${label} doit tenir sur une seule ligne.`);
            }
        },

        async deleteRow(index) {
            if (this.submitting) return;
            const confirmed = window.Toaster?.confirm
                ? await Toaster.confirm(`Supprimer cette ligne de ${this.form.filename} ?`, {
                    type: 'warning', title: 'Supprimer la ligne', confirmText: 'Supprimer', cancelText: 'Annuler',
                })
                : window.confirm(`Supprimer cette ligne de ${this.form.filename} ?`);
            if (!confirmed) return;
            const rows = this.rows.filter((_, rowIndex) => rowIndex !== index);
            try {
                await this.saveRows(rows);
            } catch (error) {
                this.error = error.message || 'Impossible de supprimer cette ligne.';
            }
        },

        async saveRows(rows) {
            const content = this.serializeRows(rows);
            await this.persistContent(content);
            this.rows = rows;
        },

        async saveDirect() {
            const formElement = document.getElementById('seo-file-form');
            if (!formElement?.reportValidity() || this.submitting) return;
            try {
                await this.persistContent(this.form.content);
                this.parseRows();
            } catch (error) {
                this.error = error.message || 'Impossible d’enregistrer le fichier.';
            }
        },

        async persistContent(content) {
            if (this.submitting) throw new Error('Une opération est déjà en cours.');
            this.submitting = true;
            this.error = '';
            try {
                const action = this.form.mode === 'create' ? 'create' : 'update';
                const result = await api.post(`/dashboard/settings/seo-files/${action}`, {
                    csrf_token: this.csrfToken,
                    filename: this.form.filename,
                    content,
                }, { toast: false });
                if (!result.success) throw new Error(result.message || 'Impossible d’enregistrer le fichier.');
                this.form.content = content;
                this.form.mode = 'edit';
                this.updateFileMetadata(content);
                Toaster.success(result.message || 'Fichier enregistré.');
            } finally {
                this.submitting = false;
            }
        },

        updateFileMetadata(content) {
            const file = this.files.find((item) => item.name === this.form.filename);
            if (!file) {
                this.files.push({
                    id: this.form.filename,
                    name: this.form.filename,
                    extension: this.form.filename.split('.').pop().toUpperCase(),
                    status: 'Manuel',
                    size: new TextEncoder().encode(content).length,
                    modified: new Date().toISOString().replace('T', ' ').slice(0, 19),
                    url: `/${this.form.filename}`,
                    generated: false,
                });
                this.availableFiles = this.availableFiles.filter((name) => name !== this.form.filename);
            } else {
                file.status = 'Manuel';
                file.size = new TextEncoder().encode(content).length;
                file.modified = new Date().toISOString().replace('T', ' ').slice(0, 19);
            }
            const table = Alpine.store('tables')?.get('seo-files-table');
            if (table) table.rows = this.files;
        },

        useStructuredEditor() {
            if (this.parseRows()) this.directMode = false;
        },

        closeEditor() {
            if (this.submitting) return;
            this.editorOpen = false;
            this.error = '';
        },

        confirmDelete(file) {
            this.pendingFile = file;
            this.error = '';
            this.deleteOpen = true;
        },

        confirmRestore(file) {
            this.pendingFile = file;
            this.error = '';
            this.restoreOpen = true;
        },

        async delete() {
            if (!this.pendingFile || this.submitting) return;
            await this.mutate('delete');
        },

        async restore() {
            if (!this.pendingFile || this.submitting) return;
            await this.mutate('restore');
        },

        async mutate(action) {
            this.submitting = true;
            this.error = '';
            try {
                const result = await api.post(`/dashboard/settings/seo-files/${action}`, {
                    csrf_token: this.csrfToken,
                    filename: this.pendingFile.name,
                }, { toast: false });
                if (!result.success) throw new Error(result.message || 'Impossible de terminer l’opération.');
                Toaster.success(result.message || 'Opération effectuée.');
                window.location.reload();
            } catch (error) {
                this.error = error.message || 'Impossible de terminer l’opération.';
            } finally {
                this.submitting = false;
            }
        },
    });
});
