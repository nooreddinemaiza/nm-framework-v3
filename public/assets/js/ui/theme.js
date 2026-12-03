// Store unique du thème. Le script anti-flash est inline dans layouts/ui-base.
document.addEventListener('alpine:init', () => {
  const KEY = 'ui.theme'; // 'light' | 'dark' | 'system'
  const mq = window.matchMedia('(prefers-color-scheme: dark)');
  Alpine.store('theme', {
    mode: localStorage.getItem(KEY) || 'system',
    get isDark() { return this.mode === 'dark' || (this.mode === 'system' && mq.matches); },
    apply() { document.documentElement.classList.toggle('dark', this.isDark); },
    set(mode) { this.mode = mode; mode === 'system' ? localStorage.removeItem(KEY) : localStorage.setItem(KEY, mode); this.apply(); },
    toggle() { this.set(this.isDark ? 'light' : 'dark'); },
    init() { mq.addEventListener('change', () => this.mode === 'system' && this.apply()); this.apply(); },
  });
});
