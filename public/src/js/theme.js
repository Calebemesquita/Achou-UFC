(() => {
    const STORAGE_KEY = 'achou-theme';
    const root = document.documentElement;
    const systemPreference = window.matchMedia('(prefers-color-scheme: dark)');
    let preference = 'system';

    try {
        const savedPreference = localStorage.getItem(STORAGE_KEY);
        if (savedPreference === 'light' || savedPreference === 'dark') {
            preference = savedPreference;
        }
    } catch {
        preference = 'system';
    }

    const currentTheme = () => preference === 'system'
        ? (systemPreference.matches ? 'dark' : 'light')
        : preference;

    const applyTheme = () => {
        root.dataset.theme = currentTheme();
    };

    applyTheme();

    const updateButton = (button) => {
        const nextTheme = currentTheme() === 'dark' ? 'light' : 'dark';
        const label = nextTheme === 'dark' ? 'Ativar tema escuro' : 'Ativar tema claro';
        const icon = button.querySelector('i');
        const text = button.querySelector('[data-theme-label]');

        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        button.setAttribute('aria-pressed', String(currentTheme() === 'dark'));
        if (icon) {
            icon.classList.toggle('bi-moon-stars', nextTheme === 'dark');
            icon.classList.toggle('bi-sun', nextTheme === 'light');
        }
        if (text) text.textContent = nextTheme === 'dark' ? 'Tema escuro' : 'Tema claro';
    };

    document.addEventListener('DOMContentLoaded', () => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'app-theme-toggle';
        button.dataset.themeToggle = '';
        button.innerHTML = '<i class="bi bi-moon-stars" aria-hidden="true"></i><span data-theme-label></span>';
        updateButton(button);

        button.addEventListener('click', () => {
            preference = currentTheme() === 'dark' ? 'light' : 'dark';
            applyTheme();
            try {
                localStorage.setItem(STORAGE_KEY, preference);
            } catch {
                // O tema continua alternável durante esta página mesmo sem armazenamento.
            }
            updateButton(button);
        });

        document.body.appendChild(button);
        systemPreference.addEventListener('change', () => {
            if (preference !== 'system') return;
            applyTheme();
            updateButton(button);
        });
    });
})();
