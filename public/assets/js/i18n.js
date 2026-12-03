// Store i18n. Dictionnaires injectés par le serveur : window.__I18N__ = {locale, messages:{...}}
document.addEventListener('alpine:init', () => {
  const boot = window.__I18N__ || { locale: 'fr-FR', messages: {} };
  Alpine.store('i18n', {
    locale: boot.locale,
    messages: boot.messages,
    t(key, params = {}) {
      const s = this.messages[this.locale]?.[key] ?? this.messages['fr-FR']?.[key] ?? key;
      return s.replace(/\{(\w+)\}/g, (_, k) => params[k] ?? '');
    },
    set(locale) {
      if (!this.messages[locale]) return;
      this.locale = locale;
      document.documentElement.lang = locale;
    },
    date(d, opts = { dateStyle: 'medium' }) { return new Intl.DateTimeFormat(this.locale, opts).format(new Date(d)); },
    number(n, opts = {}) { return new Intl.NumberFormat(this.locale, opts).format(n); },
    init() { document.documentElement.lang = this.locale; },
  });
  Alpine.store('ui', { sidebarOpen: false });
});
