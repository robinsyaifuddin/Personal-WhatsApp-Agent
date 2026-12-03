        </div> <!-- /content-body -->
    </div> <!-- /app-main -->
</div> <!-- /app-layout -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
<script>
(function() {
    // ----------------------------------------------------
    // 1. Sidebar Management
    // ----------------------------------------------------
    function initSidebar() {
        const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
        const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');

        function toggleSidebar() {
            if (window.innerWidth <= 992) {
                document.body.classList.toggle('sidebar-mobile-open');
            } else {
                document.body.classList.toggle('sidebar-closed');
            }
        }

        if (sidebarToggleBtn && !sidebarToggleBtn.dataset.bound) {
            sidebarToggleBtn.dataset.bound = 'true';
            sidebarToggleBtn.addEventListener('click', function(e) {
                e.preventDefault();
                toggleSidebar();
            });
        }

        if (sidebarCloseBtn && !sidebarCloseBtn.dataset.bound) {
            sidebarCloseBtn.dataset.bound = 'true';
            sidebarCloseBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (window.innerWidth <= 992) {
                    document.body.classList.toggle('sidebar-mobile-open');
                } else {
                    document.body.classList.toggle('sidebar-closed');
                }
            });
        }

        if (sidebarBackdrop && !sidebarBackdrop.dataset.bound) {
            sidebarBackdrop.dataset.bound = 'true';
            sidebarBackdrop.addEventListener('click', function() {
                document.body.classList.remove('sidebar-mobile-open');
                document.body.classList.add('sidebar-closed');
            });
        }
    }

    // ----------------------------------------------------
    // 2. Ultra-Fast Instant Turbo Engine (0ms Navigation)
    // ----------------------------------------------------
    const pageCache = new Map();
    const CACHE_TTL_MS = 90000; // 90 detik cache memory
    const progressBar = document.getElementById('instant-progress-bar');
    let progressTimer = null;

    function startProgress() {
        if (!progressBar) return;
        clearTimeout(progressTimer);
        progressBar.style.opacity = '1';
        progressBar.style.width = '35%';
        progressTimer = setTimeout(() => {
            progressBar.style.width = '75%';
        }, 120);
    }

    function finishProgress() {
        if (!progressBar) return;
        clearTimeout(progressTimer);
        progressBar.style.width = '100%';
        setTimeout(() => {
            progressBar.style.opacity = '0';
            setTimeout(() => {
                progressBar.style.width = '0%';
            }, 250);
        }, 150);
    }

    function isEligibleLink(anchor) {
        if (!anchor || anchor.tagName !== 'A') return false;
        const href = anchor.getAttribute('href');
        if (!href) return false;
        if (href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) return false;
        if (href.includes('logout.php') || href.includes('unzip.php')) return false;
        if (anchor.target && anchor.target !== '_self') return false;
        if (anchor.hasAttribute('download')) return false;

        // Check if same origin / relative
        try {
            const url = new URL(href, window.location.href);
            return url.origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    // Prefetch page silently into memory cache on hover/touch
    async function prefetchUrl(url) {
        const cleanUrl = url.split('#')[0];
        const cached = pageCache.get(cleanUrl);
        if (cached && (Date.now() - cached.timestamp < CACHE_TTL_MS)) {
            return cached.html;
        }

        try {
            const res = await fetch(cleanUrl, {
                headers: { 'X-Requested-With': 'InstantPage' },
                cache: 'force-cache'
            });
            if (res.ok) {
                const html = await res.text();
                pageCache.set(cleanUrl, { html, timestamp: Date.now() });
                return html;
            }
        } catch (e) {
            // Fail silently, fallback to standard link click
        }
        return null;
    }

    // Swap content and rehydrate DOM
    async function navigateTo(url, push = true) {
        const cleanUrl = url.split('#')[0];
        startProgress();

        const contentBody = document.querySelector('.content-body');
        if (contentBody) contentBody.classList.add('page-transitioning');

        let html = null;
        const cached = pageCache.get(cleanUrl);
        if (cached && (Date.now() - cached.timestamp < CACHE_TTL_MS)) {
            html = cached.html;
        } else {
            html = await prefetchUrl(cleanUrl);
        }

        if (!html) {
            // Fallback to normal navigation if fetch failed
            window.location.href = url;
            return;
        }

        // Parse fetched HTML
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        const newContent = doc.querySelector('.content-body');

        if (!newContent) {
            window.location.href = url;
            return;
        }

        // Swap Content Body
        if (contentBody) {
            contentBody.innerHTML = newContent.innerHTML;
            contentBody.classList.remove('page-transitioning');
        }

        // Update Document Title
        if (doc.title) {
            document.title = doc.title;
        }

        // Update Sidebar Active Nav Link
        const currentPath = new URL(cleanUrl, window.location.href).pathname.split('/').pop() || 'index.php';
        document.querySelectorAll('.app-sidebar .sidebar-nav-link').forEach(link => {
            const linkHref = link.getAttribute('href') || '';
            const linkPath = linkHref.split('?')[0].split('#')[0];
            if (linkPath === currentPath) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });

        // Push State
        if (push) {
            history.pushState({ url }, '', url);
        }

        // Re-execute scripts within the new content
        if (contentBody) {
            const scripts = contentBody.querySelectorAll('script');
            scripts.forEach(oldScript => {
                const newScript = document.createElement('script');
                Array.from(oldScript.attributes).forEach(attr => {
                    newScript.setAttribute(attr.name, attr.value);
                });
                newScript.textContent = oldScript.textContent;
                document.body.appendChild(newScript);
                setTimeout(() => newScript.remove(), 10);
            });
        }

        // Re-bind listeners & scroll to top
        window.scrollTo({ top: 0, behavior: 'instant' });
        initSidebar();
        bindInstantLinks();
        finishProgress();

        window.dispatchEvent(new CustomEvent('instant:page-loaded', { detail: { url } }));
    }

    function bindInstantLinks() {
        document.querySelectorAll('a').forEach(anchor => {
            if (anchor.dataset.instantBound) return;
            if (!isEligibleLink(anchor)) return;

            anchor.dataset.instantBound = 'true';
            const href = anchor.getAttribute('href');

            // Prefetch on hover (debounce 50ms)
            let hoverTimeout;
            anchor.addEventListener('mouseenter', () => {
                hoverTimeout = setTimeout(() => {
                    prefetchUrl(new URL(href, window.location.href).href);
                }, 50);
            });
            anchor.addEventListener('mouseleave', () => {
                clearTimeout(hoverTimeout);
            });
            anchor.addEventListener('touchstart', () => {
                prefetchUrl(new URL(href, window.location.href).href);
            }, { passive: true });

            // Instant Click Swap
            anchor.addEventListener('click', (e) => {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                const targetUrl = new URL(href, window.location.href).href;
                navigateTo(targetUrl, true);
            });
        });
    }

    // Handle Browser Back / Forward buttons
    window.addEventListener('popstate', (e) => {
        navigateTo(window.location.href, false);
    });

    // Initial Bindings
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            initSidebar();
            bindInstantLinks();
        });
    } else {
        initSidebar();
        bindInstantLinks();
    }
})();
</script>
</body>
</html>
