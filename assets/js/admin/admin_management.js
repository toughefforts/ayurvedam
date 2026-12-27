document.addEventListener('DOMContentLoaded', function() {
    initializeAdminManagement();
});

function initializeAdminManagement() {
    const module = document.querySelector('[data-admin-management]');
    if (!module || module.dataset.initialized === 'true') {
        return;
    }

    module.dataset.initialized = 'true';

    const featureButtons = Array.from(module.querySelectorAll('[data-admin-planned-action]'));
    const workspace = module.querySelector('[data-admin-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));

    const normalizeFeatureKey = (name) => String(name || '').trim().toLowerCase().replace(/\s+/g, '-');

    const scrollToPanel = (panel) => {
        if (!panel) {
            return;
        }

        if (typeof window.scrollAdminElementIntoView === 'function') {
            window.scrollAdminElementIntoView(panel);
            return;
        }

        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const scheduleScrollToPanel = (panel) => {
        if (!panel) {
            return;
        }

        scrollToPanel(panel);

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                scrollToPanel(panel);
            });
        }

        window.setTimeout(() => {
            scrollToPanel(panel);
        }, 140);
    };

    const scrollToSelectedCard = (panelKey, panel) => {
        if (!panel) {
            return;
        }

        let selector = '';
        if (panelKey === 'view-admin') {
            selector = '[data-view-selected-card]';
        } else if (panelKey === 'edit-admin') {
            selector = '[data-edit-selected-card]';
        }

        if (selector === '') {
            return;
        }

        const selectedCard = panel.querySelector(selector);
        if (!selectedCard) {
            return;
        }

        const performScroll = () => {
            if (typeof window.scrollAdminElementIntoView === 'function') {
                window.scrollAdminElementIntoView(selectedCard);
                return;
            }

            selectedCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };

        performScroll();

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                performScroll();
            });
        }

        window.setTimeout(() => {
            performScroll();
        }, 180);
    };

    const clearActiveFeature = () => {
        featureButtons.forEach(button => {
            button.classList.remove('is-active');
        });
    };

    const setActiveFeature = (name) => {
        featureButtons.forEach(button => {
            button.classList.toggle('is-active', button.dataset.adminPlannedAction === name);
        });
    };

    const openFeaturePanel = (panelKey) => {
        if (!workspace) {
            return null;
        }

        let activePanel = null;
        workspace.hidden = false;

        featurePanels.forEach(panel => {
            const isActive = panel.dataset.featurePanel === panelKey;
            panel.hidden = !isActive;
            if (isActive) {
                activePanel = panel;
            }
        });

        return activePanel;
    };

    const closeFeatureWorkspace = () => {
        if (!workspace) {
            return;
        }

        workspace.hidden = true;
        featurePanels.forEach(panel => {
            panel.hidden = true;
        });
        clearActiveFeature();
    };

    featureButtons.forEach(button => {
        button.addEventListener('click', function() {
            const actionName = this.dataset.adminPlannedAction || '';
            const actionKey = normalizeFeatureKey(actionName);
            const panel = openFeaturePanel(actionKey);

            setActiveFeature(actionName);

            if (panel) {
                scheduleScrollToPanel(panel);
                scrollToSelectedCard(actionKey, panel);
            }
        });
    });

    const initialFeatureKey = String(window.adminManagementInitialFeature || '').trim().toLowerCase();
    if (initialFeatureKey !== '') {
        const matchingButton = featureButtons.find(button => {
            return normalizeFeatureKey(button.dataset.adminPlannedAction || '') === initialFeatureKey;
        });

        if (matchingButton) {
            const actionName = matchingButton.dataset.adminPlannedAction || '';
            const panel = openFeaturePanel(initialFeatureKey);
            setActiveFeature(actionName);

            if (panel) {
                scheduleScrollToPanel(panel);
                scrollToSelectedCard(initialFeatureKey, panel);
            }
            return;
        }
    }

    closeFeatureWorkspace();
}

window.initializeAdminManagement = initializeAdminManagement;
