document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const navLinks = Array.from(document.querySelectorAll('.nav-link'));
    const flashMessages = Array.from(document.querySelectorAll('.message'));
    const sections = navLinks
        .map(function (link) {
            const href = link.getAttribute('href');
            if (!href || !href.startsWith('#')) {
                return null;
            }
            return document.querySelector(href);
        })
        .filter(Boolean);

    const MOBILE_BREAKPOINT = 920;
    let sectionObserver = null;

    function isMobileView() {
        return window.innerWidth <= MOBILE_BREAKPOINT;
    }

    function openSidebar() {
        if (!sidebar) {
            return;
        }

        sidebar.classList.add('open');
        body.classList.add('sidebar-open');
        menuToggle && menuToggle.setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        if (!sidebar) {
            return;
        }

        sidebar.classList.remove('open');
        body.classList.remove('sidebar-open');
        menuToggle && menuToggle.setAttribute('aria-expanded', 'false');
    }

    function toggleSidebar() {
        if (!sidebar) {
            return;
        }

        if (sidebar.classList.contains('open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    }

    function setActiveLink(targetId) {
        if (!targetId) {
            return;
        }

        navLinks.forEach(function (link) {
            const href = link.getAttribute('href');
            const isActive = href === targetId;
            link.classList.toggle('active', isActive);

            if (isActive) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    function getCurrentHash() {
        return window.location.hash && window.location.hash !== '#'
            ? window.location.hash
            : '#overview';
    }

    function handleHashNavigation() {
        const currentHash = getCurrentHash();
        setActiveLink(currentHash);

        if (isMobileView()) {
            closeSidebar();
        }
    }

    function handleOutsideClick(event) {
        if (!sidebar || !menuToggle || !isMobileView()) {
            return;
        }

        const clickedInsideSidebar = sidebar.contains(event.target);
        const clickedMenuToggle = menuToggle.contains(event.target);

        if (!clickedInsideSidebar && !clickedMenuToggle && sidebar.classList.contains('open')) {
            closeSidebar();
        }
    }

    function handleResize() {
        if (!isMobileView()) {
            body.classList.remove('sidebar-open');
            sidebar && sidebar.classList.remove('open');
            menuToggle && menuToggle.setAttribute('aria-expanded', 'false');
        }
    }

    function animateFlashMessages() {
        flashMessages.forEach(function (message, index) {
            message.style.opacity = '0';
            message.style.transform = 'translateY(-10px)';
            message.style.transition = 'opacity 0.45s ease, transform 0.45s ease';

            setTimeout(function () {
                message.style.opacity = '1';
                message.style.transform = 'translateY(0)';
            }, 120 + (index * 120));

            let closed = false;

            function removeMessage() {
                if (closed || !message.parentNode) {
                    return;
                }

                closed = true;
                message.style.opacity = '0';
                message.style.transform = 'translateY(-8px)';

                setTimeout(function () {
                    if (message.parentNode) {
                        message.parentNode.removeChild(message);
                    }
                }, 300);
            }

            if (!message.querySelector('.message-close')) {
                const closeButton = document.createElement('button');
                closeButton.type = 'button';
                closeButton.className = 'message-close';
                closeButton.setAttribute('aria-label', 'Close message');
                closeButton.innerHTML = '&times;';

                closeButton.addEventListener('click', function () {
                    removeMessage();
                });

                message.appendChild(closeButton);
            }

            setTimeout(function () {
                removeMessage();
            }, 5000);
        });
    }

    function setupNavLinks() {
        navLinks.forEach(function (link) {
            link.addEventListener('click', function () {
                const href = link.getAttribute('href') || '#overview';
                setActiveLink(href);

                if (isMobileView()) {
                    closeSidebar();
                }
            });
        });
    }

    function setupSectionObserver() {
        if (!('IntersectionObserver' in window) || sections.length === 0) {
            return;
        }

        sectionObserver = new IntersectionObserver(
            function (entries) {
                let visibleSection = null;

                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        visibleSection = '#' + entry.target.id;
                    }
                });

                if (visibleSection) {
                    setActiveLink(visibleSection);
                }
            },
            {
                root: null,
                rootMargin: '-30% 0px -55% 0px',
                threshold: 0.1
            }
        );

        sections.forEach(function (section) {
            sectionObserver.observe(section);
        });
    }

    function setupSidebar() {
        if (menuToggle && sidebar) {
            menuToggle.setAttribute('aria-expanded', 'false');

            menuToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                toggleSidebar();
            });

            sidebar.addEventListener('click', function (event) {
                event.stopPropagation();
            });
        }

        document.addEventListener('click', handleOutsideClick);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        window.addEventListener('resize', handleResize);
    }

    function setupDashboardInteractions() {
        const searchInput = document.querySelector('.search-box input[type="search"]');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const query = searchInput.value.trim().toLowerCase();
                const filterTargets = document.querySelectorAll('.timeline-item, .data-table .table-row:not(.table-head), .prescription-item, .notification-item');
                filterTargets.forEach(function (item) {
                    const text = item.textContent.toLowerCase();
                    item.style.display = query === '' || text.includes(query) ? '' : 'none';
                });
            });
        }

        const notifBtn = document.querySelector('.topbar-actions .icon-button');
        const notifPanel = document.querySelector('.notification-panel');
        if (notifBtn && notifPanel) {
            notifBtn.addEventListener('click', function () {
                notifPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                notifPanel.style.boxShadow = '0 0 0 3px rgba(15, 107, 255, 0.25)';
                setTimeout(function () {
                    notifPanel.style.boxShadow = '';
                }, 1400);
            });
        }

        const toggleEditBtn = document.getElementById('toggleProfileEdit');
        const cancelEditBtn = document.getElementById('cancelProfileEdit');
        const readView = document.getElementById('profileReadView');
        const editForm = document.getElementById('profileEditForm');
        if (toggleEditBtn && readView && editForm) {
            toggleEditBtn.addEventListener('click', function () {
                const isEditing = !editForm.hidden;
                editForm.hidden = isEditing;
                readView.hidden = !isEditing;
                toggleEditBtn.textContent = isEditing ? 'Edit Profile' : 'View Card';
            });
        }
        if (cancelEditBtn && readView && editForm && toggleEditBtn) {
            cancelEditBtn.addEventListener('click', function () {
                editForm.hidden = true;
                readView.hidden = false;
                toggleEditBtn.textContent = 'Edit Profile';
            });
        }
    }

    setupSidebar();
    setupNavLinks();
    setupSectionObserver();
    setupDashboardInteractions();
    handleHashNavigation();
    animateFlashMessages();

    window.addEventListener('hashchange', handleHashNavigation);
});