document.addEventListener('DOMContentLoaded', function() {
    initializeDoctorManagement();
    initializeDoctorAsyncForms();
});

const DOCTOR_SCROLL_TARGET_KEY = 'doctor_management_scroll_target';

function normalizeDoctorFeatureKey(name) {
    return String(name || '').trim().toLowerCase().replace(/\s+/g, '-');
}

function storeDoctorScrollTarget(targetKey) {
    const normalizedTargetKey = String(targetKey || '').trim().toLowerCase();
    if (!normalizedTargetKey) {
        return;
    }

    try {
        window.sessionStorage.setItem(DOCTOR_SCROLL_TARGET_KEY, normalizedTargetKey);
    } catch (error) {
        // Ignore storage issues.
    }
}

function consumeDoctorScrollTarget() {
    try {
        const targetKey = String(window.sessionStorage.getItem(DOCTOR_SCROLL_TARGET_KEY) || '').trim().toLowerCase();
        if (targetKey) {
            window.sessionStorage.removeItem(DOCTOR_SCROLL_TARGET_KEY);
        }
        return targetKey;
    } catch (error) {
        return '';
    }
}

function syncDoctorFeatureState(featureKey) {
    const normalizedFeatureKey = normalizeDoctorFeatureKey(featureKey);
    window.doctorManagementInitialFeature = normalizedFeatureKey;

    if (typeof window.syncReceptionPanelFeature === 'function') {
        window.syncReceptionPanelFeature('doctors', normalizedFeatureKey);
    }

    return normalizedFeatureKey;
}

function scrollDoctorElementIntoView(element, block) {
    if (!element) {
        return;
    }

    if (typeof window.scrollAdminElementIntoView === 'function') {
        window.scrollAdminElementIntoView(element);
        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: block || 'start' });
}

function scheduleDoctorElementScroll(element, block) {
    if (!element) {
        return;
    }

    const targetBlock = block || 'start';
    const performScroll = () => {
        scrollDoctorElementIntoView(element, targetBlock);
    };

    performScroll();

    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => {
            performScroll();

            window.requestAnimationFrame(() => {
                performScroll();
            });
        });
    }

    window.setTimeout(performScroll, 140);
    window.setTimeout(performScroll, 280);
    window.setTimeout(performScroll, 420);
}

function executeDoctorModuleScripts(scope) {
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

function getDoctorFlashHost(module) {
    if (!module || !module.parentNode) {
        return null;
    }

    if (module.previousElementSibling && module.previousElementSibling.matches('[data-async-flash-host="doctor"]')) {
        return module.previousElementSibling;
    }

    const existingHost = module.parentNode.querySelector('[data-async-flash-host="doctor"]');
    if (existingHost) {
        return existingHost;
    }

    const host = document.createElement('div');
    host.className = 'doctor-async-flash-host';
    host.setAttribute('data-async-flash-host', 'doctor');
    module.parentNode.insertBefore(host, module);
    return host;
}

function dismissDoctorFlashMessage(message) {
    if (!message || !message.isConnected) {
        return;
    }

    message.style.animation = 'fadeOut 0.3s ease-out forwards';
    window.setTimeout(() => {
        if (message && message.parentNode) {
            message.parentNode.removeChild(message);
        }
    }, 300);
}

function syncDoctorFlashMessages(module, responseDocument) {
    const host = getDoctorFlashHost(module);
    if (!host || !responseDocument) {
        return;
    }

    const messages = Array.from(responseDocument.querySelectorAll('.admin-flash-message'));
    host.innerHTML = messages.map((message) => message.outerHTML).join('');
    host.hidden = messages.length === 0;

    Array.from(host.querySelectorAll('.admin-flash-message')).forEach((message, index) => {
        const closeButton = message.querySelector('.flash-close');
        if (closeButton && closeButton.dataset.boundAsyncFlash !== 'true') {
            closeButton.dataset.boundAsyncFlash = 'true';
            closeButton.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                dismissDoctorFlashMessage(message);
            });
        }

        window.setTimeout(() => {
            dismissDoctorFlashMessage(message);
        }, 4000 + (index * 150));
    });
}

function resolveDoctorPanelAction(form, submitter) {
    let panelAction = '';

    if (submitter && submitter.name === 'panel_action') {
        panelAction = submitter.value || '';
    }

    if (panelAction === '') {
        const panelActionField = form.querySelector('input[name="panel_action"]');
        panelAction = panelActionField ? panelActionField.value || '' : '';
    }

    return String(panelAction).trim().toLowerCase();
}

function getDoctorFeatureScrollTarget(module, featureKey) {
    if (!module) {
        return null;
    }

    const normalizedFeatureKey = normalizeDoctorFeatureKey(featureKey);

    if (normalizedFeatureKey === 'edit-doctor') {
        return module.querySelector('[data-doctor-edit-selected-card]')
            || module.querySelector('[data-feature-panel="edit-doctor"]');
    }

    if (normalizedFeatureKey === 'view-doctor') {
        return module.querySelector('[data-doctor-view-selected-card]')
            || module.querySelector('[data-feature-panel="view-doctor"]');
    }

    return module.querySelector('[data-feature-panel="' + normalizedFeatureKey + '"]');
}

function getDoctorActionNameForFeature(featureKey) {
    const normalizedFeatureKey = normalizeDoctorFeatureKey(featureKey);
    const actionNames = {
        'add-doctor': 'Add Doctor',
        'delete-doctor': 'Delete Doctor',
        'edit-doctor': 'Edit Doctor',
        'view-doctor': 'View Doctor',
        'search-doctor': 'Search Doctor',
        'doctor-analytics': 'Doctor Analytics'
    };

    return actionNames[normalizedFeatureKey] || '';
}

function revealDoctorSelectedCard(module, featureKey) {
    if (!module) {
        return;
    }

    const normalizedFeatureKey = normalizeDoctorFeatureKey(featureKey);
    const targetElement = getDoctorFeatureScrollTarget(module, normalizedFeatureKey);

    if (!targetElement) {
        return;
    }

    ensureDoctorFeatureVisible(module, normalizedFeatureKey);
    scheduleDoctorElementScroll(targetElement, 'start');

    if (normalizedFeatureKey === 'edit-doctor') {
        const firstField = targetElement.querySelector('input:not([type="hidden"]), select, textarea');
        if (firstField && typeof firstField.focus === 'function') {
            window.setTimeout(() => {
                try {
                    firstField.focus({ preventScroll: true });
                } catch (error) {
                    firstField.focus();
                }
            }, 180);
        }
    }
}

function ensureDoctorFeatureVisible(module, featureKey) {
    if (!module) {
        return null;
    }

    const normalizedFeatureKey = normalizeDoctorFeatureKey(featureKey);
    if (!normalizedFeatureKey) {
        return null;
    }

    const workspace = module.querySelector('[data-doctor-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));
    const targetPanel = module.querySelector('[data-feature-panel="' + normalizedFeatureKey + '"]');
    const targetActionName = getDoctorActionNameForFeature(normalizedFeatureKey);
    const featureButtons = Array.from(module.querySelectorAll('[data-doctor-planned-action]'));

    if (workspace) {
        workspace.hidden = false;
    }

    featurePanels.forEach((panel) => {
        panel.hidden = panel !== targetPanel;
    });

    if (targetActionName) {
        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.doctorPlannedAction === targetActionName);
        });
    }

    return targetPanel;
}

function resolveDoctorFeatureKey(form, module, submitter) {
    let panelAction = resolveDoctorPanelAction(form, submitter);

    if (panelAction === 'doctor_add') {
        return 'add-doctor';
    }

    if (panelAction.startsWith('doctor_delete')) {
        return 'delete-doctor';
    }

    if (panelAction.startsWith('doctor_edit') || panelAction === 'doctor_update') {
        return 'edit-doctor';
    }

    if (panelAction.startsWith('doctor_view')) {
        return 'view-doctor';
    }

    if (panelAction.startsWith('doctor_search')) {
        return 'search-doctor';
    }

    const parentPanel = form.closest('[data-feature-panel]');
    if (parentPanel && String(parentPanel.dataset.featurePanel || '').trim() !== '') {
        return normalizeDoctorFeatureKey(parentPanel.dataset.featurePanel);
    }

    const activeButton = module ? module.querySelector('[data-doctor-planned-action].is-active') : null;
    if (activeButton) {
        return normalizeDoctorFeatureKey(activeButton.dataset.doctorPlannedAction || '');
    }

    if (form.matches('[data-doctor-top-search-form]')) {
        return 'search-doctor';
    }

    return '';
}

async function submitDoctorFormAsync(form, submitter) {
    const currentModule = form.closest('[data-doctor-management]');
    if (!currentModule || form.dataset.asyncSubmitting === 'true') {
        return;
    }

    form.dataset.asyncSubmitting = 'true';

    const panelAction = resolveDoctorPanelAction(form, submitter);
    const featureKey = resolveDoctorFeatureKey(form, currentModule, submitter);
    const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
    submitButtons.forEach((button) => {
        button.disabled = true;
    });

    if (submitter && 'disabled' in submitter) {
        submitter.disabled = true;
    }

    if (panelAction === 'doctor_edit_select') {
        storeDoctorScrollTarget('edit-selected');
    }

    if (panelAction === 'doctor_view_select') {
        storeDoctorScrollTarget('view-selected');
    }

    try {
        const method = String(form.getAttribute('method') || 'GET').trim().toUpperCase();
        const action = form.getAttribute('action') || window.location.href;
        const formData = new FormData(form);

        if (submitter && submitter.name && !formData.has(submitter.name)) {
            formData.append(submitter.name, submitter.value || '');
        }

        const requestedFeatureKey = normalizeDoctorFeatureKey(featureKey || window.doctorManagementInitialFeature || '');
        formData.set('requested_section', 'doctors');
        formData.set('requested_feature', requestedFeatureKey);
        formData.set('requested_doctor_feature', requestedFeatureKey);

        let requestUrl = action;
        const fetchOptions = {
            method,
            credentials: 'same-origin',
            redirect: 'follow',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        if (method === 'GET') {
            const queryString = new URLSearchParams();
            formData.forEach((value, key) => {
                if (typeof value === 'string') {
                    queryString.append(key, value);
                }
            });

            const separator = action.includes('?') ? '&' : '?';
            requestUrl = queryString.toString() === '' ? action : action + separator + queryString.toString();
        } else {
            fetchOptions.body = formData;
        }

        const response = await fetch(requestUrl, fetchOptions);
        const markup = await response.text();
        const parser = new DOMParser();
        const responseDocument = parser.parseFromString(markup, 'text/html');
        const nextModule = responseDocument.querySelector('[data-doctor-management]');

        if (!response.ok || !nextModule) {
            window.location.href = response.url || action;
            return;
        }

        const replacement = document.importNode(nextModule, true);
        currentModule.replaceWith(replacement);

        syncDoctorFeatureState(featureKey);
        syncDoctorFlashMessages(replacement, responseDocument);
        ensureDoctorFeatureVisible(replacement, featureKey);
        initializeDoctorManagement();
        initializeDoctorAsyncForms();
        executeDoctorModuleScripts(replacement);

        if (panelAction === 'doctor_edit_select') {
            revealDoctorSelectedCard(replacement, 'edit-doctor');
        }

        if (panelAction === 'doctor_view_select') {
            revealDoctorSelectedCard(replacement, 'view-doctor');
        }

        if (featureKey !== '') {
            const targetElement = getDoctorFeatureScrollTarget(replacement, featureKey);
            if (targetElement) {
                scheduleDoctorElementScroll(targetElement, 'start');
            }
        }
    } catch (error) {
        const fallbackUrl = form.getAttribute('action') || window.location.href;
        window.location.href = fallbackUrl;
    } finally {
        if (form.isConnected) {
            delete form.dataset.asyncSubmitting;
            submitButtons.forEach((button) => {
                button.disabled = false;
            });

            if (submitter && 'disabled' in submitter) {
                submitter.disabled = false;
            }
        }
    }
}

function initializeDoctorAsyncForms() {
    const module = document.querySelector('[data-doctor-management]');
    if (!module) {
        return;
    }

    const actionButtons = Array.from(module.querySelectorAll('button[type="submit"]'));
    actionButtons.forEach((button) => {
        if (button.dataset.asyncClickBound === 'true') {
            return;
        }

        button.dataset.asyncClickBound = 'true';
        button.addEventListener('click', (event) => {
            const form = button.form;
            if (!form || form.closest('[data-doctor-management]') !== module) {
                return;
            }

            const panelAction = resolveDoctorPanelAction(form, button);
            if (!panelAction || (!panelAction.startsWith('doctor_edit') && !panelAction.startsWith('doctor_view'))) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            submitDoctorFormAsync(form, button);
        });
    });

    const forms = Array.from(module.querySelectorAll('form'));
    forms.forEach((form) => {
        if (form.dataset.asyncBound === 'true') {
            return;
        }

        form.dataset.asyncBound = 'true';
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }

            const submitter = event.submitter || null;
            event.preventDefault();
            submitDoctorFormAsync(form, submitter);
        });
    });
}

function initializeDoctorManagement() {
    const module = document.querySelector('[data-doctor-management]');
    if (!module || module.dataset.initialized === 'true') {
        return;
    }

    module.dataset.initialized = 'true';

    const featureButtons = Array.from(module.querySelectorAll('[data-doctor-planned-action]'));
    const workspace = module.querySelector('[data-doctor-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));
    const selectedEditCard = module.querySelector('[data-doctor-edit-selected-card]');
    const selectedViewCard = module.querySelector('[data-doctor-view-selected-card]');
    const pendingScrollTarget = consumeDoctorScrollTarget();

    const scrollToSelectedCard = (panelKey, panel) => {
        if (!panel) {
            return;
        }

        let selector = '';
        if (panelKey === 'view-doctor') {
            selector = '[data-doctor-view-selected-card]';
        } else if (panelKey === 'edit-doctor') {
            selector = '[data-doctor-edit-selected-card]';
        }

        if (selector === '') {
            return;
        }

        const selectedCard = panel.querySelector(selector);
        if (!selectedCard) {
            return;
        }

        const performScroll = () => {
            scrollDoctorElementIntoView(selectedCard);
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
        featureButtons.forEach((button) => {
            button.classList.remove('is-active');
        });
    };

    const setActiveFeature = (name) => {
        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.doctorPlannedAction === name);
        });
    };

    const openFeaturePanel = (panelKey) => {
        if (!workspace) {
            return null;
        }

        let activePanel = null;
        workspace.hidden = false;

        featurePanels.forEach((panel) => {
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
        featurePanels.forEach((panel) => {
            panel.hidden = true;
        });
        clearActiveFeature();
    };

    featureButtons.forEach((button) => {
        button.addEventListener('click', function() {
            const actionName = this.dataset.doctorPlannedAction || '';
            const actionKey = normalizeDoctorFeatureKey(actionName);
            if (actionKey !== '') {
                syncDoctorFeatureState(actionKey);
            }
            const panel = openFeaturePanel(actionKey);

            setActiveFeature(actionName);

            if (panel) {
                scheduleDoctorElementScroll(panel);
                scrollToSelectedCard(actionKey, panel);
            }
        });
    });

    const initialFeatureKey = String(window.doctorManagementInitialFeature || '').trim().toLowerCase();
    if (initialFeatureKey !== '') {
        const matchingButton = featureButtons.find((button) => {
            return normalizeDoctorFeatureKey(button.dataset.doctorPlannedAction || '') === initialFeatureKey;
        });

        if (matchingButton) {
            const actionName = matchingButton.dataset.doctorPlannedAction || '';
            const panel = openFeaturePanel(initialFeatureKey);
            setActiveFeature(actionName);

            if (initialFeatureKey === 'edit-doctor' && selectedEditCard) {
                scheduleDoctorElementScroll(selectedEditCard, 'start');
                return;
            }

            if (initialFeatureKey === 'view-doctor' && selectedViewCard) {
                scheduleDoctorElementScroll(selectedViewCard, 'start');
                return;
            }

            if (panel) {
                scheduleDoctorElementScroll(panel, 'start');
                scrollToSelectedCard(initialFeatureKey, panel);
            }
            return;
        }
    }

    closeFeatureWorkspace();

    if (pendingScrollTarget === 'edit-selected' && selectedEditCard) {
        ensureDoctorFeatureVisible(module, 'edit-doctor');
        scheduleDoctorElementScroll(selectedEditCard, 'start');
        return;
    }

    if (pendingScrollTarget === 'view-selected' && selectedViewCard) {
        ensureDoctorFeatureVisible(module, 'view-doctor');
        scheduleDoctorElementScroll(selectedViewCard, 'start');
    }
}

window.initializeDoctorManagement = initializeDoctorManagement;
window.initializeDoctorAsyncForms = initializeDoctorAsyncForms;
window.submitDoctorFormAsync = submitDoctorFormAsync;
