(function() {
    const VALID_STYLES = ['academic', 'editorial', 'retro2005'];

    function getDefaultStyle() {
        return (window.EXAMKIT_DEFAULT_STYLE && VALID_STYLES.includes(window.EXAMKIT_DEFAULT_STYLE))
            ? window.EXAMKIT_DEFAULT_STYLE
            : 'editorial';
    }

    function getDefaultAccent() {
        const c = window.EXAMKIT_DEFAULT_ACCENT;
        return (typeof c === 'string' && /^#[0-9a-fA-F]{6}$/.test(c)) ? c : '';
    }

    function darkenHex(hex, percent) {
        if (!/^#[0-9a-fA-F]{6}$/.test(hex)) return hex;
        const num = parseInt(hex.slice(1), 16);
        let r = (num >> 16) & 255;
        let g = (num >> 8) & 255;
        let b = num & 255;
        const factor = (100 - percent) / 100;
        r = Math.max(0, Math.min(255, Math.round(r * factor)));
        g = Math.max(0, Math.min(255, Math.round(g * factor)));
        b = Math.max(0, Math.min(255, Math.round(b * factor)));
        return '#' + [r, g, b].map(x => x.toString(16).padStart(2, '0')).join('');
    }

    function getActiveStyle() {
        const saved = localStorage.getItem('ui_style');
        return VALID_STYLES.includes(saved) ? saved : getDefaultStyle();
    }

    function applyStyle(styleName) {
        if (!VALID_STYLES.includes(styleName)) styleName = getDefaultStyle();
        const link = document.getElementById('theme-css');
        if (link) {
            const targetHref = 'themes/' + styleName + '.css?v=2';
            if (!link.getAttribute('href') || !link.getAttribute('href').startsWith('themes/' + styleName + '.css')) {
                link.setAttribute('href', targetHref);
            }
        }
        document.documentElement.setAttribute('data-ui-style', styleName);
        document.querySelectorAll('.js-style-select').forEach(sel => {
            sel.value = styleName;
        });
    }

    function applyDarkMode(isDark) {
        document.documentElement.classList.toggle('dark', isDark);
        document.querySelectorAll('.js-dark-switch').forEach(cb => {
            cb.checked = isDark;
        });
    }

    function applyAccentColor(hex) {
        const root = document.documentElement;
        if (hex && /^#[0-9a-fA-F]{6}$/.test(hex)) {
            root.style.setProperty('--accent', hex);
            root.style.setProperty('--accent-hover', darkenHex(hex, 16));
        } else {
            root.style.removeProperty('--accent');
            root.style.removeProperty('--accent-hover');
        }
        const effective = (hex && /^#[0-9a-fA-F]{6}$/.test(hex)) ? hex.toLowerCase() : getDefaultAccent().toLowerCase();
        document.querySelectorAll('.js-accent-picker').forEach(inp => {
            if (effective) inp.value = effective;
        });
        document.querySelectorAll('.js-accent-swatch').forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.color && btn.dataset.color.toLowerCase() === effective);
        });
    }

    window.setUiStyle = function(styleName) {
        if (!VALID_STYLES.includes(styleName)) return;
        localStorage.setItem('ui_style', styleName);
        applyStyle(styleName);
    };

    window.setDarkMode = function(isDark) {
        localStorage.setItem('theme', isDark ? 'dark' : 'light');
        applyDarkMode(!!isDark);
    };

    window.setAccentColor = function(hex) {
        if (!/^#[0-9a-fA-F]{6}$/.test(hex)) return;
        localStorage.setItem('ui_accent', hex);
        applyAccentColor(hex);
    };

    window.resetAccentColor = function() {
        localStorage.removeItem('ui_accent');
        applyAccentColor(getDefaultAccent());
    };

    function closeSettingsMenu() {
        const menu = document.getElementById('settings-menu');
        const btn = document.querySelector('.btn-settings-gear');
        if (menu) menu.classList.remove('is-open');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    window.toggleSettingsMenu = function(event) {
        if (event) event.stopPropagation();
        const menu = document.getElementById('settings-menu');
        const btn = document.querySelector('.btn-settings-gear');
        if (!menu) return;
        const willOpen = !menu.classList.contains('is-open');
        menu.classList.toggle('is-open', willOpen);
        if (btn) btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    };

    document.addEventListener('click', function(e) {
        const wrap = document.querySelector('.settings-wrap');
        if (wrap && !wrap.contains(e.target)) closeSettingsMenu();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeSettingsMenu();
    });

    // Živá synchronizace mezi kartami a boční nápovědou (iframe)
    window.addEventListener('storage', function(e) {
        if (e.key === 'theme') {
            applyDarkMode(e.newValue === 'dark');
        } else if (e.key === 'ui_style' && e.newValue) {
            applyStyle(e.newValue);
        } else if (e.key === 'ui_accent') {
            applyAccentColor(e.newValue || getDefaultAccent());
        }
    });

    function initThemeUI() {
        const isDark = localStorage.getItem('theme') === 'dark' ||
            (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches);
        applyDarkMode(isDark);
        applyStyle(getActiveStyle());
        const savedAccent = localStorage.getItem('ui_accent');
        applyAccentColor(savedAccent || getDefaultAccent());
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initThemeUI);
    } else {
        initThemeUI();
    }
})();
