/**
 * ==========================================================
 * ADMIN PANEL CORE DYNAMIC CONTENT LOADING
 * Handles tab-based content loading without page refresh
 * ==========================================================
 */

// Global variables
let currentActiveButton = null;
let currentContent = null;
let loadedCssFiles = new Set(); // Track loaded CSS files
const ADMIN_ACTIVE_SECTION_KEY = 'admin_active_section';
const ADMIN_LAZY_SECTIONS = new Set(['patients', 'doctors', 'appointments', 'reports', 'team-access', 'activity-logs', 'file-manager', 'departments', 'donation', 'hospital', 'settings', 'blog', 'wellness']);
const ADMIN_SECTION_LOAD_PROMISES = new Map();
const MOBILE_SIDEBAR_BREAKPOINT = 900;

/**
 * Initialize the admin panel dynamic loading
 */
document.addEventListener('DOMContentLoaded', function() {
    normalizeAdminPanelUrl();
    initializeAdminSidebar();
    dispatchQueuedAdminAlerts();

    // Initialize button event listeners
    initializeButtonListeners();
    
    // Initialize search functionality
    initializeSearch();
    
    // Initialize event delegation for dynamically loaded content
    initializeEventDelegation();
    
    // Initialize admin panel navigation
    initializeAdminNavigation();
    
    // Initialize CSRF token
    initializeCSRFToken();
    
    // Initialize dashboard cards
    initializeDashboardCards();

    // Prefetch lazy sections in the background for instant zero-wait clicks
    initializeAdminSectionPrefetch();
});

/**
 * Initialize CSRF token for admin panel
 */
function initializeCSRFToken() {
    // CSRF token will be set by the PHP template
    if (typeof window.csrfToken !== 'undefined') {
        setCSRFToken(window.csrfToken);
    }
}

/**
 * Set CSRF token for AJAX requests
 */
function setCSRFToken(token) {
    window.csrfToken = token;
}

function getStoredAdminSection() {
    try {
        return String(window.sessionStorage.getItem(ADMIN_ACTIVE_SECTION_KEY) || '').trim();
    } catch (error) {
        return '';
    }
}

function storeAdminSection(sectionId) {
    const normalizedSectionId = String(sectionId || '').trim();
    if (!normalizedSectionId) {
        return;
    }

    try {
        window.sessionStorage.setItem(ADMIN_ACTIVE_SECTION_KEY, normalizedSectionId);
    } catch (error) {
        // Ignore storage issues and keep the panel working.
    }
}

function getAdminPanelUrl() {
    return window.adminPanelBaseUrl || window.location.pathname;
}

function buildSectionFragmentUrl(sectionId) {
    const url = new URL(getAdminPanelUrl(), window.location.origin);
    url.searchParams.set('fragment', sectionId);

    return url.toString();
}

function getLazySectionLabel(sectionId) {
    const labels = {
        patients: 'patients workspace',
        doctors: 'doctors workspace',
        appointments: 'appointments workspace',
        reports: 'reports workspace',
        'team-access': 'team access workspace',
        'activity-logs': 'activity logs workspace',
        messages: 'messages workspace',
        'file-manager': 'file manager workspace',
        departments: 'departments workspace',
        donation: 'donation desk',
        hospital: 'hospital content',
        settings: 'website settings',
        blog: 'blog workspace',
        wellness: 'wellness programs'
    };

    return labels[sectionId] || 'section';
}

function createSectionLoadingMarkup(sectionId) {
    const label = getLazySectionLabel(sectionId);

    return `
        <div class="admin-section-placeholder is-loading" data-admin-section-placeholder>
            <div class="admin-section-placeholder-icon">
                <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
            </div>
            <h3>Loading ${label}</h3>
            <p>Fresh data aur controls abhi load ho rahe hain.</p>
        </div>
    `;
}

function createSectionErrorMarkup(sectionId) {
    const label = getLazySectionLabel(sectionId);

    return `
        <div class="admin-section-placeholder is-error" data-admin-section-placeholder>
            <div class="admin-section-placeholder-icon">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            </div>
            <h3>Unable to load ${label}</h3>
            <p>Please retry once. Agar issue repeat ho to page refresh kar sakte hain.</p>
        </div>
    `;
}

function executeSectionScripts(scope) {
    if (!scope) {
        return;
    }

    const scripts = Array.from(scope.querySelectorAll('script'));
    scripts.forEach((oldScript) => {
        const newScript = document.createElement('script');

        Array.from(oldScript.attributes).forEach((attribute) => {
            newScript.setAttribute(attribute.name, attribute.value);
        });

        if (!oldScript.src) {
            newScript.textContent = oldScript.textContent;
        }

        oldScript.parentNode.replaceChild(newScript, oldScript);
    });
}

function initializeLazySectionFeatures(section) {
    if (!section) {
        return;
    }

    if (section.dataset.sectionInitialized === 'true') {
        return;
    }

    if (section.dataset.sectionInjected === 'true') {
        executeSectionScripts(section);
    }

    section.dataset.sectionInitialized = 'true';

    const sectionId = section.id || '';
    if (sectionId === 'patients') {
        window.initializePatientManagement?.();
        window.initializePatientAsyncForms?.();
        window.initializePendingPatientUi?.();
        return;
    }

    if (sectionId === 'doctors') {
        window.initializeDoctorManagement?.();
        window.initializeDoctorAsyncForms?.();
        return;
    }

    if (sectionId === 'appointments') {
        window.initializeAppointmentManagement?.();
        window.initializeAppointmentAsyncForms?.();
        window.initializeDeleteAppointmentPreview?.();
        return;
    }

    if (sectionId === 'team-access') {
        window.initializeAdminManagement?.();
    }
}

async function ensureSectionLoaded(sectionId) {
    const section = findAdminSection(sectionId);
    if (!section) {
        return null;
    }

    if (!ADMIN_LAZY_SECTIONS.has(sectionId)) {
        return section;
    }

    if (section.dataset.sectionLoaded === 'true') {
        initializeLazySectionFeatures(section);
        return section;
    }

    if (ADMIN_SECTION_LOAD_PROMISES.has(sectionId)) {
        return ADMIN_SECTION_LOAD_PROMISES.get(sectionId);
    }

    section.dataset.sectionLoading = 'true';
    section.innerHTML = createSectionLoadingMarkup(sectionId);

    const loadPromise = fetch(buildSectionFragmentUrl(sectionId), {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'text/html'
        }
    })
        .then(async (response) => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const markup = await response.text();
            section.innerHTML = markup;
            section.dataset.sectionLoaded = 'true';
            section.dataset.sectionInjected = 'true';
            delete section.dataset.sectionInitialized;
            initializeLazySectionFeatures(section);
            return section;
        })
        .catch((error) => {
            console.error('Section load error:', error);
            section.innerHTML = createSectionErrorMarkup(sectionId);
            return section;
        })
        .finally(() => {
            delete section.dataset.sectionLoading;
            ADMIN_SECTION_LOAD_PROMISES.delete(sectionId);
        });

    ADMIN_SECTION_LOAD_PROMISES.set(sectionId, loadPromise);
    return loadPromise;
}

function isMobileAdminViewport() {
    return window.matchMedia(`(max-width: ${MOBILE_SIDEBAR_BREAKPOINT}px)`).matches;
}

function setAdminSidebarState(isOpen) {
    const shouldOpen = Boolean(isOpen) && isMobileAdminViewport();
    const toggleButton = document.querySelector('[data-admin-sidebar-toggle]');

    document.body.classList.toggle('admin-sidebar-open', shouldOpen);

    if (toggleButton) {
        toggleButton.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    }
}

function closeAdminSidebar() {
    setAdminSidebarState(false);
}

function initializeAdminSidebar() {
    const toggleButton = document.querySelector('[data-admin-sidebar-toggle]');
    const closeButtons = document.querySelectorAll('[data-admin-sidebar-close]');

    if (toggleButton) {
        toggleButton.addEventListener('click', function () {
            const isOpen = document.body.classList.contains('admin-sidebar-open');
            setAdminSidebarState(!isOpen);
        });
    }

    closeButtons.forEach((button) => {
        button.addEventListener('click', function () {
            closeAdminSidebar();
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAdminSidebar();
        }
    });

    window.addEventListener('resize', function () {
        if (!isMobileAdminViewport()) {
            closeAdminSidebar();
        }
    });
}

async function dispatchQueuedAdminAlerts() {
    if (!window.adminHasQueuedAlerts || !window.csrfToken || !getAdminPanelUrl()) {
        return;
    }

    window.adminHasQueuedAlerts = false;

    const formData = new FormData();
    formData.append('panel_action', 'dispatch_admin_alerts');
    formData.append('csrf_token', window.csrfToken);

    try {
        await fetch(getAdminPanelUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        });
    } catch (error) {
        console.error('Queued alert dispatch failed:', error);
    }
}

/**
 * Initialize admin panel navigation
 */
function findAdminSection(sectionId) {
    const section = document.getElementById(sectionId);
    return section && section.classList.contains('admin-section') ? section : null;
}

function normalizeAdminPanelUrl() {
    const baseUrl = window.adminPanelBaseUrl || window.location.pathname;
    const currentUrl = new URL(window.location.href);
    const cleanUrl = `${baseUrl}${currentUrl.search}`;
    const targetPath = new URL(baseUrl, window.location.origin).pathname;

    if (currentUrl.pathname !== targetPath || currentUrl.hash) {
        window.history.replaceState(null, '', cleanUrl);
    }
}

function scrollAdminElementIntoView(element) {
    if (!element) {
        return;
    }

    const scrollContainer = document.querySelector('.admin-main');
    const topbar = document.querySelector('.admin-topbar');
    const topbarHeight = topbar ? topbar.offsetHeight + 16 : 96;
    const canUseContainerScroll = (() => {
        if (!scrollContainer) {
            return false;
        }

        const styles = window.getComputedStyle(scrollContainer);
        const overflowY = String(styles.overflowY || '').toLowerCase();
        const isScrollableOverflow = overflowY === 'auto' || overflowY === 'scroll' || overflowY === 'overlay';

        return isScrollableOverflow && scrollContainer.scrollHeight > scrollContainer.clientHeight + 2;
    })();

    if (canUseContainerScroll) {
        const containerRect = scrollContainer.getBoundingClientRect();
        const elementRect = element.getBoundingClientRect();
        const targetTop = scrollContainer.scrollTop + (elementRect.top - containerRect.top) - topbarHeight;

        scrollContainer.scrollTo({
            top: Math.max(0, targetTop),
            behavior: 'smooth'
        });
        return;
    }

    const absoluteTop = window.scrollY + element.getBoundingClientRect().top - topbarHeight;
    window.scrollTo({
        top: Math.max(0, absoluteTop),
        behavior: 'smooth'
    });
}

function setActiveAdminNav(sectionId) {
    const navLinks = document.querySelectorAll('.admin-nav [data-admin-open-section]');
    navLinks.forEach(link => {
        const targetId = link.dataset.adminOpenSection || '';
        link.classList.toggle('active', targetId === sectionId);
    });
}

function initializeAdminNavigation() {
    const triggers = document.querySelectorAll('[data-admin-open-section]');
    triggers.forEach(trigger => {
        trigger.addEventListener('click', async function(e) {
            const targetId = this.dataset.adminOpenSection || 'overview';
            const targetSection = findAdminSection(targetId);

            e.preventDefault();
            if (targetId !== 'overview' && !targetSection) {
                return;
            }

            await openAdminSection(targetId);
        });
    });
}

/**
 * Initialize dashboard cards functionality
 */
function initializeDashboardCards() {
    const cards = document.querySelectorAll('.admin-dashboard-card[data-card-target]');
    const serverInitialTarget = String(window.adminInitialSection || 'overview').trim() || 'overview';
    const storedTarget = getStoredAdminSection();
    const initialTarget = serverInitialTarget !== 'overview' ? serverInitialTarget : (storedTarget || serverInitialTarget);

    openAdminSection(initialTarget, { scroll: false });

    cards.forEach(card => {
        const cardTarget = card.dataset.cardTarget;
        if (!cardTarget) {
            return;
        }

        card.setAttribute('role', 'button');
        card.setAttribute('tabindex', '0');

        card.addEventListener('click', function() {
            handleDashboardCardClick(cardTarget);
        });

        card.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                handleDashboardCardClick(cardTarget);
            }
        });
    });
}

/**
 * Hide all sections except specified one
 */
function hideAllSectionsExcept(exceptSectionId) {
    const sections = document.querySelectorAll('.admin-section');
    if (!sections.length) {
        return '';
    }

    const fallbackSection = findAdminSection('overview') || sections[0];
    const targetSection = findAdminSection(exceptSectionId) || fallbackSection;

    sections.forEach(section => {
        const isActive = section === targetSection;
        const activeDisplay = section.classList.contains('admin-overview-shell') ? 'grid' : 'block';
        section.hidden = !isActive;
        section.style.display = isActive ? activeDisplay : 'none';
        section.setAttribute('aria-hidden', isActive ? 'false' : 'true');
        section.classList.toggle('is-active', isActive);
    });

    setActiveAdminNav(targetSection.id);
    storeAdminSection(targetSection.id);
    return targetSection.id;
}

function initializeAdminSectionPrefetch() {
    const triggers = document.querySelectorAll('.admin-dashboard-card[data-card-target], [data-admin-open-section]');
    triggers.forEach((trigger) => {
        const targetId = trigger.dataset.cardTarget || trigger.dataset.adminOpenSection || '';
        if (!targetId || !ADMIN_LAZY_SECTIONS.has(targetId)) {
            return;
        }
        const warm = () => { ensureSectionLoaded(targetId); };
        trigger.addEventListener('pointerenter', warm, { once: true, passive: true });
        trigger.addEventListener('focusin', warm, { once: true, passive: true });
    });

    const runIdlePrefetch = () => {
        const queue = Array.from(ADMIN_LAZY_SECTIONS);
        let idx = 0;
        const next = () => {
            if (idx >= queue.length) return;
            const secId = queue[idx++];
            ensureSectionLoaded(secId).finally(() => {
                window.setTimeout(next, 60);
            });
        };
        next();
    };

    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(runIdlePrefetch, { timeout: 1200 });
    } else {
        window.setTimeout(runIdlePrefetch, 250);
    }
}

async function openAdminSection(sectionId, options = {}) {
    const activeSectionId = hideAllSectionsExcept(sectionId || 'overview');
    const shouldScroll = options.scroll !== false;
    const targetSection = await ensureSectionLoaded(activeSectionId);

    closeAdminSidebar();

    if (shouldScroll && targetSection) {
        scrollAdminElementIntoView(targetSection);
    }

    return activeSectionId;
}

/**
 * Handle dashboard card clicks
 */
function handleDashboardCardClick(cardTarget) {
    openAdminSection(cardTarget || 'overview');
}

/**
 * Load patients management
 */
function loadPatientsManagement() {
    handleDashboardCardClick('patients');
}

/**
 * Load admin users management
 */
function loadAdminUsers() {
    smoothScrollToSection('team-access');
}

/**
 * Load doctors management
 */
function loadDoctorsManagement() {
    handleDashboardCardClick('doctors');
}

/**
 * Load activity logs
 */
function loadActivityLogs() {
    handleDashboardCardClick('activity-logs');
}

/**
 * Load departments management
 */
function loadDepartments() {
    handleDashboardCardClick('departments');
}

/**
 * Load donation management
 */
function loadDonationManagement() {
    handleDashboardCardClick('donation');
}

/**
 * Load hospital management
 */
function loadHospitalManagement() {
    handleDashboardCardClick('hospital');
}

/**
 * Load settings
 */
function loadSettings() {
    handleDashboardCardClick('settings');
}

/**
 * Load reports
 */
function loadReports() {
    handleDashboardCardClick('reports');
}

/**
 * Load messages
 */
function loadMessages() {
    handleDashboardCardClick('messages');
}

/**
 * Load blog management
 */
function loadBlogManagement() {
    handleDashboardCardClick('blog');
}

/**
 * Load wellness management
 */
function loadWellnessManagement() {
    handleDashboardCardClick('wellness');
}

/**
 * Load reception management
 */
function loadReceptionManagement() {
    console.log('Loading reception management...');
}

/**
 * Smooth scroll function
 */
function smoothScrollToSection(sectionId) {
    const adminSection = findAdminSection(sectionId);
    if (adminSection) {
        handleDashboardCardClick(sectionId);
        return;
    }

    const element = document.getElementById(sectionId);
    if (element) {
        scrollAdminElementIntoView(element);
    }
}

/**
 * Initialize button event listeners
 */
function initializeButtonListeners() {
    // Add click event listener to all admin management buttons
    const buttons = document.querySelectorAll('.actions-left .admin-btn');
    buttons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            loadContent(this);
        });
    });
}

/**
 * Load content dynamically based on button endpoint
 * @param {HTMLElement} button - The clicked button
 */
function loadContent(button) {
    if (!button || !button.dataset.endpoint) {
        console.error('Invalid button or missing endpoint');
        return;
    }
    
    // Update active button state
    updateActiveButton(button);
    
    // Get endpoint and load content
    const endpoint = button.dataset.endpoint;
    const contentArea = document.querySelector('#content-container');
    
    if (!contentArea) {
        console.error('Content area #content-container not found');
        return;
    }
    
    // Show loading state
    showLoadingState(contentArea);
    
    // Load appropriate CSS files first, then content
    loadCssForEndpoint(endpoint)
        .then(() => {
            // After CSS is loaded, fetch content
            return fetchContent(endpoint);
        })
        .then(html => {
            contentArea.innerHTML = html;
            currentContent = endpoint;
            contentArea.style.opacity = '1';
            contentArea.style.transform = 'translateY(0)';
            initializeContentFunctionality(contentArea);
        })
        .catch(error => {
            console.error('Error loading content:', error);
            showErrorState(contentArea, error);
        });
}

/**
 * Update active button styling
 * @param {HTMLElement} activeButton - The button to activate
 */
function updateActiveButton(activeButton) {
    // Remove active class from all buttons
    const buttons = document.querySelectorAll('.actions-left .admin-btn, .admin-actions-bar .admin-btn');
    buttons.forEach(btn => btn.classList.remove('active'));
    
    // Add active class to clicked button
    activeButton.classList.add('active');
    currentActiveButton = activeButton;
}

/**
 * Load appropriate CSS files based on endpoint
 * @param {string} endpoint - The endpoint URL
 * @returns {Promise} - Promise that resolves when all CSS files are loaded
 */
function loadCssForEndpoint(endpoint) {
    const appRoot = window.adminAppRoot || '';
    const cssMappings = {
        'analytics.php': [
            `${appRoot}/assets/css/admin/analytics.css`
        ]
    };
    
    // Find which CSS files to load based on endpoint
    let cssFilesToLoad = [];
    for (const [key, cssFiles] of Object.entries(cssMappings)) {
        if (endpoint.includes(key)) {
            cssFilesToLoad = cssFiles;
            break;
        }
    }
    
    // Load each CSS file and return Promise that resolves when all are loaded
    const cssPromises = cssFilesToLoad.map(cssFile => {
        if (!loadedCssFiles.has(cssFile)) {
            return loadCssFile(cssFile);
        } else {
            return Promise.resolve(); // Already loaded
        }
    });
    
    return Promise.all(cssPromises);
}

/**
 * Load a single CSS file dynamically
 * @param {string} cssUrl - URL of the CSS file to load
 */
function loadCssFile(cssUrl) {
    return new Promise((resolve, reject) => {
        // Check if CSS is already loaded
        if (document.querySelector(`link[href="${cssUrl}"]`)) {
            loadedCssFiles.add(cssUrl);
            resolve();
            return;
        }
        
        // Show loading message in console
        console.log(`Loading CSS: ${cssUrl}`);
        
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = cssUrl;
        link.onload = () => {
            loadedCssFiles.add(cssUrl);
            console.log(`✓ CSS loaded successfully: ${cssUrl}`);
            resolve();
        };
        link.onerror = () => {
            console.error(`✗ Failed to load CSS: ${cssUrl}`);
            // Don't reject the promise to avoid breaking the flow, just log the error
            resolve();
        };
        
        document.head.appendChild(link);
    });
}

/**
 * Fetch content from endpoint
 * @param {string} endpoint - The URL to fetch content from
 * @returns {Promise<string>} - The HTML content
 */
async function fetchContent(endpoint) {
    try {
        const response = await fetch(endpoint, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html,application/json'
            }
        });
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        const contentType = response.headers.get('content-type');
        
        if (contentType && contentType.includes('application/json')) {
            // Handle JSON responses (for analytics data, etc.)
            const data = await response.json();
            return renderJSONContent(data, endpoint);
        } else {
            // Handle HTML responses (for forms, etc.)
            return await response.text();
        }
    } catch (error) {
        console.error('Fetch error:', error);
        throw error;
    }
}

/**
 * Render JSON content to HTML
 * @param {Object} data - The JSON data
 * @param {string} endpoint - The original endpoint for context
 * @returns {string} - HTML content
 */
function renderJSONContent(data, endpoint) {
    if (data.status === 'error') {
        return `
            <div class="error-state">
                <div class="error-state-icon">
                    <i class="fa-solid fa-exclamation-triangle"></i>
                </div>
                <h4>Error Loading Content</h4>
                <p>${data.message || 'Unknown error occurred'}</p>
                <button class="admin-btn primary" onclick="location.reload()">
                    <i class="fa-solid fa-refresh"></i> Retry
                </button>
            </div>
        `;
    }
    
    // Handle analytics data
    if (endpoint.includes('analytics.php')) {
        return renderAnalyticsContent(data);
    }
    
    // Default JSON rendering
    return `
        <div class="json-content">
            <pre>${JSON.stringify(data, null, 2)}</pre>
        </div>
    `;
}

/**
 * Render analytics content
 * @param {Object} data - Analytics data
 * @returns {string} - HTML content
 */
function renderAnalyticsContent(data) {
    if (!data.data) {
        return `
            <div class="error-state">
                <div class="error-state-icon">
                    <i class="fa-solid fa-exclamation-triangle"></i>
                </div>
                <h4>No Analytics Data</h4>
                <p>Unable to load analytics information.</p>
            </div>
        `;
    }
    
    const analytics = data.data;
    
    return `
        <div class="analytics-dashboard">
            <div class="analytics-grid">
                <div class="analytics-card">
                    <div class="analytics-icon total">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.total_patients || 0}</h3>
                        <p>Total Patients</p>
                    </div>
                </div>
                <div class="analytics-card">
                    <div class="analytics-icon approved">
                        <i class="fa-solid fa-user-check"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.approved_patients || 0}</h3>
                        <p>Approved</p>
                    </div>
                </div>
                <div class="analytics-card">
                    <div class="analytics-icon pending">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.pending_patients || 0}</h3>
                        <p>Pending</p>
                    </div>
                </div>
                <div class="analytics-card">
                    <div class="analytics-icon rejected">
                        <i class="fa-solid fa-user-times"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.rejected_patients || 0}</h3>
                        <p>Rejected</p>
                    </div>
                </div>
            </div>
        </div>
    `;
}


/**
 * Show loading state
 * @param {HTMLElement} container - The container to show loading in
 */
function showLoadingState(container) {
    container.innerHTML = `
        <div class="loading-state">
            <div class="loading-spinner">
                <i class="fa-solid fa-spinner fa-spin"></i>
                <p>Loading content...</p>
            </div>
        </div>
    `;
}

/**
 * Show error state
 * @param {HTMLElement} container - The container to show error in
 * @param {Error} error - The error that occurred
 */
function showErrorState(container, error) {
    container.innerHTML = `
        <div class="error-state">
            <div class="error-state-icon">
                <i class="fa-solid fa-exclamation-triangle"></i>
            </div>
            <h4>Error Loading Content</h4>
            <p>${error.message || 'Unable to load content. Please try again.'}</p>
            <button class="admin-btn primary" onclick="location.reload()">
                <i class="fa-solid fa-refresh"></i> Retry
            </button>
        </div>
    `;
}

/**
 * Initialize search functionality
 */
function initializeSearch() {
    const searchInput = document.querySelector('#admin-search');
    const clearBtn = document.querySelector('.search-close-btn');
    
    if (searchInput) {
        // Debounced search
        let searchTimeout;
        searchInput.addEventListener('input', function(e) {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                performSearch(e.target.value);
            }, 300);
        });
    }
    
    if (clearBtn) {
        clearBtn.addEventListener('click', clearSearch);
    }
}

/**
 * Perform search with current active endpoint
 * @param {string} query - Search query
 */
function performSearch(query) {
    if (!currentActiveButton || !currentActiveButton.dataset.endpoint) {
        return;
    }
    
    let endpoint = currentActiveButton.dataset.endpoint;
    
    // Add search parameter to endpoint
    if (query.trim()) {
        const separator = endpoint.includes('?') ? '&' : '?';
        endpoint += `${separator}search=${encodeURIComponent(query.trim())}`;
    }
    
    // Reload content with search
    fetchContent(endpoint)
        .then(html => {
            const contentArea = document.querySelector('#content-container');
            if (contentArea) {
                contentArea.innerHTML = html;
                initializeContentFunctionality(contentArea);
            }
        })
        .catch(error => {
            console.error('Search error:', error);
            const contentArea = document.querySelector('#content-container');
            if (contentArea) {
                showErrorState(contentArea, error);
            }
        });
}

/**
 * Clear search and reload current content
 */
function clearSearch() {
    const searchInput = document.querySelector('#admin-search');
    if (searchInput) {
        searchInput.value = '';
        searchInput.focus();
    }
    
    // Reload current content without search
    if (currentActiveButton) {
        loadContent(currentActiveButton);
    }
}

/**
 * Initialize event delegation for dynamically loaded content
 */
function initializeEventDelegation() {
    const contentArea = document.querySelector('#content-container');
    
    if (contentArea) {
        // Handle clicks on dynamically loaded elements
        contentArea.addEventListener('click', function(e) {
            // Handle form submissions for dynamically loaded forms
            if (e.target.closest('form')) {
                handleFormSubmission(e);
            }
        });
    }
}

/**
 * Initialize functionality for dynamically loaded content
 * @param {HTMLElement} container - The container with new content
 */
function initializeContentFunctionality(container) {
    // Re-initialize any form validation
    const forms = container.querySelectorAll('form');
    forms.forEach(form => {
        // Add form validation if needed
        if (!form.hasAttribute('data-initialized')) {
            form.setAttribute('data-initialized', 'true');
            // Form initialization logic here
        }
    });
    
    // Re-initialize tooltips, modals, etc.
    // Add any other initialization needed for dynamic content
}


/**
 * Handle form submission for dynamically loaded forms
 * @param {Event} e - Click event
 */
async function handleFormSubmission(e) {
    const form = e.target.closest('form');
    if (!form || form.hasAttribute('data-ajax-handled')) {
        return;
    }
    
    e.preventDefault();
    form.setAttribute('data-ajax-handled', 'true');
    
    try {
        const formData = new FormData(form);
        const response = await fetch(form.action || window.location.href, {
            method: form.method || 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.status === 'success') {
            // Content loaded successfully
            console.log('Form submission successful');
        } else {
            alert(result.message || 'Form submission failed');
        }
    } catch (error) {
        console.error('Form submission error:', error);
        alert('Error submitting form. Please try again.');
    } finally {
        form.removeAttribute('data-ajax-handled');
    }
}

// Utility functions
function getStatusClass(status) {
    switch (status.toLowerCase()) {
        case 'approved': return 'success';
        case 'rejected': return 'danger';
        case 'pending': return 'warning';
        default: return 'secondary';
    }
}

function getStatusIcon(status) {
    switch (status.toLowerCase()) {
        case 'approved': return 'fa-check-circle';
        case 'rejected': return 'fa-times-circle';
        case 'pending': return 'fa-clock';
        default: return 'fa-question-circle';
    }
}

function capitalizeFirst(str) {
    return str.charAt(0).toUpperCase() + str.slice(1).toLowerCase();
}

function formatDate(dateStr) {
    if (!dateStr) return 'N/A';
    try {
        return new Date(dateStr).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch {
        return dateStr;
    }
}

// Global function for backward compatibility
window.loadContent = loadContent;
window.clearSearch = clearSearch;
window.smoothScrollToSection = smoothScrollToSection;
window.setCSRFToken = setCSRFToken;
window.scrollAdminElementIntoView = scrollAdminElementIntoView;
