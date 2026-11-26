// ========== Enhanced UI behaviors + theme + language ==========
(function () {
    'use strict';

    const select = sel => document.querySelector(sel);
    const selectAll = sel => Array.from(document.querySelectorAll(sel));

    const html = document.documentElement;

    // Year
    const yearEl = document.getElementById('year');
    if (yearEl) yearEl.textContent = new Date().getFullYear();

    // ------------------ CSRF PROTECTION ------------------
    let csrfToken = '';

    async function fetchCsrfToken() {
        try {
            const response = await fetch('get-csrf-token.php');
            const data = await response.json();
            if (data.success) {
                csrfToken = data.csrf_token;
                // Expose globally for pages that need to check readiness
                window.pracCsrfToken = csrfToken;
                // Dispatch event
                window.dispatchEvent(new CustomEvent('prac-csrf-ready', { detail: csrfToken }));
            }
        } catch (error) {
            // Silent fail - don't expose internal errors
        }
    }

    // Fetch token on load
    fetchCsrfToken();

    // Intercept all fetch requests to add CSRF token to JSON bodies
    const originalFetch = window.fetch;
    window.fetch = async function (url, options) {
        if (options && options.method === 'POST' && options.body && typeof options.body === 'string') {
            try {
                const body = JSON.parse(options.body);
                if (!body.csrf_token && csrfToken) {
                    body.csrf_token = csrfToken;
                    options.body = JSON.stringify(body);
                }
            } catch (e) {
                // Not JSON or other error, ignore
            }
        }
        return originalFetch(url, options);
    };

    // ------------------ THEME TOGGLE ------------------
    const themeToggle = document.getElementById('themeToggle');
    const storedTheme = localStorage.getItem('prac-theme');

    // Apply stored theme or default to dark
    if (storedTheme === 'light' || storedTheme === 'dark') {
        html.setAttribute('data-theme', storedTheme);
    } else {
        html.setAttribute('data-theme', 'dark');
        localStorage.setItem('prac-theme', 'dark');
    }

    function updateThemeButtonLabel() {
        const current = html.getAttribute('data-theme') || 'dark';
        if (!themeToggle) return;
        themeToggle.textContent = current === 'dark' ? '🌙 Dark' : '☀️ Light';
    }

    // Initialize theme button
    updateThemeButtonLabel();

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const current = html.getAttribute('data-theme');
            const next = current === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', next);
            localStorage.setItem('prac-theme', next);
            updateThemeButtonLabel();
        });
    }

    // ------------------ LANGUAGE SELECTOR WITH SEARCH ------------------
    const langBtn = document.getElementById('langBtn');
    const langDropdown = document.getElementById('langDropdown');
    const langSearch = document.getElementById('langSearch');
    const langList = document.getElementById('langList');
    const langFlag = document.getElementById('langFlag');
    const langCode = document.getElementById('langCode');

    // Language data with flags and names
    const languages = [
        { code: 'en', flag: '🇺🇸', name: 'English', nativeName: 'English' },
        { code: 'es', flag: '🇪🇸', name: 'Spanish', nativeName: 'Español' },
        { code: 'ar', flag: '🇸🇦', name: 'Arabic', nativeName: 'العربية' },
        { code: 'de', flag: '🇩🇪', name: 'German', nativeName: 'Deutsch' },
        { code: 'fr', flag: '🇫🇷', name: 'French', nativeName: 'Français' },
        { code: 'it', flag: '🇮🇹', name: 'Italian', nativeName: 'Italiano' },
        { code: 'pt', flag: '🇵🇹', name: 'Portuguese', nativeName: 'Português' },
        { code: 'ru', flag: '🇷🇺', name: 'Russian', nativeName: 'Русский' },
        { code: 'zh', flag: '🇨🇳', name: 'Chinese', nativeName: '中文' },
        { code: 'ja', flag: '🇯🇵', name: 'Japanese', nativeName: '日本語' },
        { code: 'ko', flag: '🇰🇷', name: 'Korean', nativeName: '한국어' },
        { code: 'nl', flag: '🇳🇱', name: 'Dutch', nativeName: 'Nederlands' },
        { code: 'pl', flag: '🇵🇱', name: 'Polish', nativeName: 'Polski' },
        { code: 'tr', flag: '🇹🇷', name: 'Turkish', nativeName: 'Türkçe' },
        { code: 'hi', flag: '🇮🇳', name: 'Hindi', nativeName: 'हिन्दी' }
    ];

    // Translations object (your full translations remain unchanged)
    const translations = {
        en: {
            'nav.features': 'Features',
            'nav.live': 'Live exchange',
            'nav.usecases': 'Use cases',
            'nav.security': 'Security',
            'nav.login': 'Log in',
            'nav.getStarted': 'Get started',
            'hero.title': 'The world’s money app.',
            'footer.brand': 'PRAC — Pay • Receive • Convert',
            'footer.security': 'Security',
            'footer.support': 'Support',
            'footer.rates': 'Rates'
        },
        es: {
            'nav.features': 'Características',
            'nav.live': 'Cambio en vivo',
            'nav.usecases': 'Casos de uso',
            'nav.security': 'Seguridad',
            'nav.login': 'Iniciar sesión',
            'nav.getStarted': 'Empezar',
            'hero.title': 'La aplicación de dinero del mundo.',
            'footer.brand': 'PRAC — Pagar • Recibir • Convertir',
            'footer.security': 'Seguridad',
            'footer.support': 'Soporte',
            'footer.rates': 'Tasas'
        },
        ar: {
            'nav.features': 'الميزات',
            'nav.live': 'صرف مباشر',
            'nav.usecases': 'حالات الاستخدام',
            'nav.security': 'الأمان',
            'nav.login': 'تسجيل الدخول',
            'nav.getStarted': 'ابدأ الآن',
            'hero.title': 'تطبيق المال العالمي.',
            'footer.brand': 'PRAC — ادفع • استلم • حول',
            'footer.security': 'الأمان',
            'footer.support': 'الدعم',
            'footer.rates': 'الأسعار'
        }
    };

    let currentLang = localStorage.getItem('prac-lang') || 'en';
    
    // --- Google Translate Universal Integration ---
    function initGoogleTranslate() {
        if (window.googleTranslateElementInit) return;
        
        // Hide Google's native UI as much as possible via script logic
        window.googleTranslateElementInit = function() {
            new google.translate.TranslateElement({
                pageLanguage: 'en',
                includedLanguages: '', // All languages
                layout: google.translate.TranslateElement.InlineLayout.SIMPLE,
                autoDisplay: false
            }, 'google_translate_element');
            
            // Trigger translation after a short delay to ensure initialization
            setTimeout(triggerTranslation, 1000);
        };

        const script = document.createElement('script');
        script.src = "//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit";
        document.head.appendChild(script);

        // Add a hidden container for the widget
        const div = document.createElement('div');
        div.id = "google_translate_element";
        div.style.display = "none";
        document.body.appendChild(div);
    }

    let translationRetryCount = 0;
    const maxTranslationRetries = 20;

    function triggerTranslation() {
        const lang = localStorage.getItem('prac-lang') || 'en';
        
        // Reset count on new trigger
        if (arguments[0] === true) translationRetryCount = 0;

        if (lang === 'en') {
            const iframe = document.querySelector('iframe.goog-te-menu-frame');
            if (iframe) {
                try {
                    const doc = iframe.contentDocument || iframe.contentWindow.document;
                    const restoreBtn = doc.querySelector('.goog-te-menu2-item span.text:nth-child(2)');
                    if (restoreBtn) {
                        restoreBtn.click();
                        return;
                    }
                } catch (e) { console.log("Iframe access blocked"); }
            }
            // Fallback for revert
            const select = document.querySelector('select.goog-te-combo');
            if (select) {
                select.value = 'en';
                select.dispatchEvent(new Event('change'));
            }
            return;
        }

        const select = document.querySelector('select.goog-te-combo');
        if (select) {
            if (select.value !== lang) {
                select.value = lang;
                select.dispatchEvent(new Event('change'));
            }
        } else {
            // Retry if not ready, with a limit to avoid infinite loops
            if (translationRetryCount < maxTranslationRetries) {
                translationRetryCount++;
                setTimeout(triggerTranslation, 500);
            }
        }
    }

    // Initialize on load
    initGoogleTranslate();

    html.setAttribute('lang', currentLang);
    html.setAttribute('dir', (currentLang === 'ar' || currentLang === 'he' || currentLang === 'fa') ? 'rtl' : 'ltr');

    function applyTranslations(lang) {
        // Now handled by Google Translate
        localStorage.setItem('prac-lang', lang);
        html.setAttribute('lang', lang);
        html.setAttribute('dir', (lang === 'ar' || lang === 'he' || lang === 'fa') ? 'rtl' : 'ltr');
        triggerTranslation();
    }

    function updateLangButton() {
        if (!langFlag || !langCode) return;
        const lang = languages.find(l => l.code === currentLang);
        if (lang) {
            langFlag.textContent = lang.flag;
            langCode.textContent = lang.code.toUpperCase();
        }
    }

    function renderLangList(filter = '') {
        if (!langList) return;

        const filtered = languages.filter(lang => {
            const search = filter.toLowerCase();
            return lang.name.toLowerCase().includes(search) ||
                lang.nativeName.toLowerCase().includes(search) ||
                lang.code.toLowerCase().includes(search);
        });

        if (filtered.length === 0) {
            langList.innerHTML = '<div class="lang-no-results">No languages found</div>';
            return;
        }

        langList.innerHTML = filtered.map(lang => {
            const isActive = lang.code === currentLang;
            const isAvailable = availableLangs.includes(lang.code);
            return `
                <div class="lang-item ${isActive ? 'active' : ''} ${!isAvailable ? 'disabled' : ''}" 
                     data-lang="${lang.code}" 
                     ${!isAvailable ? 'style="opacity: 0.5; cursor: not-allowed;"' : ''}>
                    <span class="lang-flag">${lang.flag}</span>
                    <span class="lang-item-name">${lang.nativeName}</span>
                    <span class="lang-item-code">${lang.code.toUpperCase()}</span>
                    ${isActive ? '<span style="color: var(--accent1);">✓</span>' : ''}
                    ${!isAvailable ? '<span style="font-size: 10px; color: var(--muted);">(Coming soon)</span>' : ''}
                </div>
            `;
        }).join('');

        // Add click handlers
        langList.querySelectorAll('.lang-item:not(.disabled)').forEach(item => {
            item.addEventListener('click', () => {
                const langCode = item.getAttribute('data-lang');
                if (availableLangs.includes(langCode)) {
                    currentLang = langCode;
                    localStorage.setItem('prac-lang', currentLang);
                    applyTranslations(currentLang);
                    updateLangButton();
                    langDropdown.classList.remove('show');
                    langSearch.value = '';
                    renderLangList();
                }
            });
        });
    }

    // Toggle dropdown
    if (langBtn && langDropdown) {
        langBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            langDropdown.classList.toggle('show');
            if (langDropdown.classList.contains('show')) {
                langSearch.focus();
                renderLangList();
            }
        });
    }

    // Search functionality
    if (langSearch) {
        langSearch.addEventListener('input', (e) => {
            renderLangList(e.target.value);
        });
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', (e) => {
        if (langDropdown && langBtn &&
            !langDropdown.contains(e.target) &&
            !langBtn.contains(e.target)) {
            langDropdown.classList.remove('show');
            langSearch.value = '';
        }
    });

    // Close on escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && langDropdown && langDropdown.classList.contains('show')) {
            langDropdown.classList.remove('show');
            langSearch.value = '';
        }
    });

    applyTranslations(currentLang);
    updateLangButton();

    // ------------------ Menu toggle ------------------
    const menuBtn = document.getElementById('menuBtn');
    const mainNav = document.getElementById('mainNav');
    if (menuBtn && mainNav) {
        menuBtn.addEventListener('click', () => mainNav.classList.toggle('show'));
    }

    // Fade-up via IntersectionObserver
    const fadeUpObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('in');
            }
        });
    }, { threshold: 0.1 });
    selectAll('.fade-up').forEach(el => fadeUpObserver.observe(el));

    // Scroll progress
    const scrollProgress = document.getElementById('scrollProgress');
    if (scrollProgress) {
        window.addEventListener('scroll', () => {
            const windowHeight = document.documentElement.scrollHeight - window.innerHeight;
            const scrolled = (window.scrollY / windowHeight);
            scrollProgress.style.transform = `scaleX(${scrolled})`;
        });
    }

    // Navbar scroll effect
    const mainHeader = document.getElementById('mainHeader');
    if (mainHeader) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                mainHeader.classList.add('scrolled');
            } else {
                mainHeader.classList.remove('scrolled');
            }
        });
    }

    // Particles
    const particlesContainer = document.getElementById('particles');
    if (particlesContainer) {
        for (let i = 0; i < 30; i++) {
            const particle = document.createElement('div');
            particle.className = 'particle';
            particle.style.left = Math.random() * 100 + '%';
            particle.style.top = Math.random() * 100 + '%';
            particle.style.setProperty('--tx', (Math.random() - 0.5) * 400 + 'px');
            particle.style.setProperty('--ty', (Math.random() - 0.5) * 400 + 'px');
            particle.style.animationDelay = Math.random() * 20 + 's';
            particle.style.animationDuration = (15 + Math.random() * 10) + 's';
            particlesContainer.appendChild(particle);
        }
    }

    // Floating card parallax
    const card = document.getElementById('floatingCard');
    let bounds = card ? card.getBoundingClientRect() : { left: 0, top: 0, width: 0, height: 0 };
    let isHovering = false;

    function getClientCoords(e) {
        if (e.touches && e.touches[0]) {
            return { x: e.touches[0].clientX, y: e.touches[0].clientY };
        }
        if ('clientX' in e && 'clientY' in e) {
            return { x: e.clientX, y: e.clientY };
        }
        return null;
    }

    function handleMove(e) {
        if (!card || !isHovering) return;
        const coords = getClientCoords(e);
        if (!coords) return;

        const x = coords.x - (bounds.left + bounds.width / 2);
        const y = coords.y - (bounds.top + bounds.height / 2);
        const rx = (-y / (bounds.height || 1)) * 10;
        const ry = (x / (bounds.width || 1)) * 15;

        card.style.animation = 'none';
        card.style.transform = `translateZ(20px) rotateX(${rx}deg) rotateY(${ry}deg) scale(1.02)`;
    }

    function resetCard() {
        if (card) {
            card.style.animation = '';
            card.style.transform = '';
        }
        isHovering = false;
    }

    if (card) {
        card.addEventListener('mouseenter', () => {
            isHovering = true;
            bounds = card.getBoundingClientRect();
        });
        card.addEventListener('mouseleave', resetCard);
        window.addEventListener('pointermove', handleMove);
        window.addEventListener('resize', () => {
            if (card) bounds = card.getBoundingClientRect();
        });
    }

    // FX updates
    function randomVariance(n, spread) {
        return +((n + (Math.random() * 2 - 1) * spread).toFixed(4));
    }

    function updateFx() {
        const usd_eur = randomVariance(0.93, 0.003);
        const usd_gbp = randomVariance(0.79, 0.003);
        const usd_mad = randomVariance(10.25, 0.08);

        const elEur = document.getElementById('rate-usd-eur');
        const elGbp = document.getElementById('rate-usd-gbp');
        const elMad = document.getElementById('rate-usd-mad');
        const fxRate = document.getElementById('fxRate');

        if (elEur) {
            elEur.style.animation = 'counter 0.5s var(--ease)';
            setTimeout(() => elEur.style.animation = '', 500);
            elEur.textContent = usd_eur;
        }
        if (elGbp) {
            elGbp.style.animation = 'counter 0.5s var(--ease)';
            setTimeout(() => elGbp.style.animation = '', 500);
            elGbp.textContent = usd_gbp;
        }
        if (elMad) {
            elMad.style.animation = 'counter 0.5s var(--ease)';
            setTimeout(() => elMad.style.animation = '', 500);
            elMad.textContent = usd_mad;
        }
        if (fxRate) {
            fxRate.textContent = `1 USD → ${usd_eur} EUR`;
        }
    }

    setInterval(updateFx, 3000);
    updateFx();

    // Transfer simulations
    function parseBalanceText(text) {
        return parseFloat(String(text).replace(/,/g, '')) || 12430;
    }

    window.simulateTransfer = function () {
        const b = document.getElementById('balanceAmount');
        if (!b) return;

        let val = parseBalanceText(b.textContent);
        const amount = Math.floor(Math.random() * 300 + 50);
        val = Math.max(0, val - amount);

        b.classList.add('animate-counter');
        b.textContent = Math.round(val).toLocaleString();
        setTimeout(() => b.classList.remove('animate-counter'), 500);

        pulseCard('#ff6b6b');
        showNotification(`Sent $${amount}`, 'send');
    }

    window.simulateReceive = function () {
        const b = document.getElementById('balanceAmount');
        if (!b) return;

        let val = parseBalanceText(b.textContent);
        const amount = Math.floor(Math.random() * 1200 + 100);
        val = val + amount;

        b.classList.add('animate-counter');
        b.textContent = Math.round(val).toLocaleString();
        setTimeout(() => b.classList.remove('animate-counter'), 500);

        pulseCard('#5af78e');
        showNotification(`Received $${amount}`, 'receive');
    }

    function pulseCard(color) {
        if (!card || !card.animate) return;
        card.animate([
            { boxShadow: '0 50px 100px rgba(2,6,23,0.9), 0 0 0 1px rgba(255,255,255,0.05)' },
            { boxShadow: `0 50px 150px ${color}88, 0 0 0 2px ${color}44` },
            { boxShadow: '0 50px 100px rgba(2,6,23,0.9), 0 0 0 1px rgba(255,255,255,0.05)' }
        ], { duration: 800, easing: 'ease-out' });
    }

    // ------------------ NOTIFICATIONS & LOADING ------------------

    // Create toast container
    const toastContainer = document.createElement('div');
    toastContainer.className = 'toast-container';
    document.body.appendChild(toastContainer);

    window.showNotification = function (message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;

        let icon = 'ℹ️';
        if (type === 'success') icon = '✅';
        if (type === 'error') icon = '❌';
        if (type === 'warning') icon = '⚠️';

        toast.innerHTML = `
            <span class="toast-icon">${icon}</span>
            <span class="toast-message">${message}</span>
        `;

        toastContainer.appendChild(toast);

        // Trigger animation
        requestAnimationFrame(() => {
            toast.classList.add('show');
        });

        // Remove after delay
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => {
                toast.remove();
            }, 400);
        }, 4000);
    };

    window.setButtonLoading = function (btn, isLoading, loadingText = 'Loading...') {
        if (!btn) return;

        if (isLoading) {
            btn.dataset.originalText = btn.textContent;
            btn.classList.add('loading');
            // We don't change text content directly to keep width if possible, 
            // but for this design we might want to just hide text via CSS (color: transparent)
            // and show spinner. 
            // However, if we want to show "Loading..." text, we can:
            // btn.textContent = loadingText; 
            // But our CSS uses ::after for spinner and makes text transparent.
            // Let's stick to the CSS spinner approach which is cleaner.
            btn.disabled = true;
        } else {
            btn.classList.remove('loading');
            btn.disabled = false;
            // Restore text if we changed it, but with CSS approach we don't need to.
        }
    };

    // Close nav on click (mobile)
    selectAll('#mainNav a').forEach(a => {
        a.addEventListener('click', () => {
            if (mainNav && mainNav.classList.contains('show')) {
                mainNav.classList.remove('show');
            }
        });
    });

    // Smooth scroll
    selectAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const href = this.getAttribute('href');
            if (href.length > 1) {
                e.preventDefault();
                const target = document.querySelector(href);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    });

    // ------------------ PASSWORD VISIBILITY TOGGLE ------------------
    window.togglePassword = function(inputId, btn) {
        const input = document.getElementById(inputId);
        if (!input || !btn) return;
        if (input.type === 'password') {
            input.type = 'text';
            btn.textContent = '🔒';
        } else {
            input.type = 'password';
            btn.textContent = '👁';
        }
    };

    // ------------------ SESSION TIMEOUT WARNING ------------------
    const SESSION_TIMEOUT = 24 * 60 * 60 * 1000; // 24 hours in ms
    const WARNING_TIME = 5 * 60 * 1000; // 5 minutes before expiry
    
    function showSessionWarning() {
        const warning = confirm('Your session will expire in 5 minutes. Do you want to stay logged in?');
        if (warning) {
            // Extend session by calling an API
            fetch('check-session.php', { method: 'POST', credentials: 'same-origin' })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        localStorage.setItem('sessionCreated', Date.now());
                        showNotification('Session extended');
                    }
                });
        } else {
            window.location.href = 'logout.php';
        }
    }

    // Check session timeout on page load
    const sessionCreated = localStorage.getItem('sessionCreated');
    if (sessionCreated && document.getElementById('loginForm')) {
        const timeSinceCreated = Date.now() - parseInt(sessionCreated);
        if (timeSinceCreated > SESSION_TIMEOUT - WARNING_TIME) {
            showSessionWarning();
        } else if (timeSinceCreated > SESSION_TIMEOUT) {
            window.location.href = 'logout.php';
        }
    }

    // Store session creation time on login
    window.addEventListener('prac-csrf-ready', function() {
        if (!localStorage.getItem('sessionCreated')) {
            localStorage.setItem('sessionCreated', Date.now());
        }
    });

    // Check session periodically
    setInterval(() => {
        const sc = localStorage.getItem('sessionCreated');
        if (!sc) return;
        const elapsed = Date.now() - parseInt(sc);
        if (elapsed > SESSION_TIMEOUT - WARNING_TIME && elapsed < SESSION_TIMEOUT) {
            // This would show warning once
            if (!localStorage.getItem('sessionWarningShown')) {
                localStorage.setItem('sessionWarningShown', 'true');
                showSessionWarning();
            }
        }
    }, 60000); // Check every minute
    // ------------------ LOGOUT HANDLER ------------------
    const globalLogoutBtn = document.getElementById('logoutBtn');
    if (globalLogoutBtn) {
        globalLogoutBtn.addEventListener('click', function(e) {
            // Clear local storage
            localStorage.removeItem('prac_user');
            // Allow navigation to logout.php (or set explicitly if needed)
            if (globalLogoutBtn.getAttribute('href') === '#') {
                e.preventDefault();
                window.location.href = 'logout.php';
            }
        });
    }
})();

