document.addEventListener('DOMContentLoaded', function() {
    initializePatientManagement();
    initializePatientAsyncForms();
    initializePendingPatientUi();
});

const PATIENT_SCROLL_TARGET_KEY = 'patient_management_scroll_target';

function normalizePatientFeatureKey(name) {
    return String(name || '').trim().toLowerCase().replace(/\s+/g, '-');
}

function storePatientScrollTarget(targetKey) {
    const normalizedTargetKey = String(targetKey || '').trim().toLowerCase();
    if (!normalizedTargetKey) {
        return;
    }

    try {
        window.sessionStorage.setItem(PATIENT_SCROLL_TARGET_KEY, normalizedTargetKey);
    } catch (error) {
        // Ignore storage issues.
    }
}

function consumePatientScrollTarget() {
    try {
        const targetKey = String(window.sessionStorage.getItem(PATIENT_SCROLL_TARGET_KEY) || '').trim().toLowerCase();
        if (targetKey) {
            window.sessionStorage.removeItem(PATIENT_SCROLL_TARGET_KEY);
        }
        return targetKey;
    } catch (error) {
        return '';
    }
}

function syncPatientFeatureState(featureKey) {
    const normalizedFeatureKey = normalizePatientFeatureKey(featureKey);
    window.patientInitialFeature = normalizedFeatureKey;

    if (typeof window.syncReceptionPanelFeature === 'function') {
        window.syncReceptionPanelFeature('patients', normalizedFeatureKey);
    }

    return normalizedFeatureKey;
}

function scrollPatientElementIntoView(element, block) {
    if (!element) {
        return;
    }

    if (typeof window.scrollAdminElementIntoView === 'function') {
        window.scrollAdminElementIntoView(element);
        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: block || 'start' });
}

function schedulePatientElementScroll(element, block) {
    if (!element) {
        return;
    }

    const targetBlock = block || 'start';
    const performScroll = () => {
        scrollPatientElementIntoView(element, targetBlock);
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

    window.setTimeout(performScroll, 120);
    window.setTimeout(performScroll, 260);
}

function executePatientModuleScripts(scope) {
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

function getPatientFlashHost(module) {
    if (!module || !module.parentNode) {
        return null;
    }

    if (module.previousElementSibling && module.previousElementSibling.matches('[data-async-flash-host="patient"]')) {
        return module.previousElementSibling;
    }

    const existingHost = module.parentNode.querySelector('[data-async-flash-host="patient"]');
    if (existingHost) {
        return existingHost;
    }

    const host = document.createElement('div');
    host.className = 'patient-async-flash-host';
    host.setAttribute('data-async-flash-host', 'patient');
    module.parentNode.insertBefore(host, module);
    return host;
}

function dismissManagedFlashMessage(message) {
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

function syncPatientFlashMessages(module, responseDocument) {
    const host = getPatientFlashHost(module);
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
                dismissManagedFlashMessage(message);
            });
        }

        window.setTimeout(() => {
            dismissManagedFlashMessage(message);
        }, 4000 + (index * 150));
    });
}

function resolvePatientPanelAction(form, submitter) {
    if (submitter && submitter.name === 'panel_action') {
        return String(submitter.value || '').trim().toLowerCase();
    }

    const panelActionField = form.querySelector('input[name="panel_action"]');
    return panelActionField ? String(panelActionField.value || '').trim().toLowerCase() : '';
}

function getPatientFeatureScrollTarget(module, featureKey) {
    if (!module) {
        return null;
    }

    const normalizedFeatureKey = normalizePatientFeatureKey(featureKey);

    if (normalizedFeatureKey === 'edit-patient') {
        return module.querySelector('[data-edit-selected-card]') || module.querySelector('[data-feature-panel="edit-patient"]');
    }

    if (normalizedFeatureKey === 'view-patient') {
        return module.querySelector('[data-view-selected-card]') || module.querySelector('[data-feature-panel="view-patient"]');
    }

    if (normalizedFeatureKey === 'pending-patients') {
        return module.querySelector('[data-pending-selected-card]') || module.querySelector('[data-feature-panel="pending-patients"]');
    }

    if (normalizedFeatureKey === 'rejected-patients') {
        return module.querySelector('[data-rejected-selected-card]') || module.querySelector('[data-feature-panel="rejected-patients"]');
    }

    if (normalizedFeatureKey === 'approved-patients') {
        return module.querySelector('[data-approved-selected-card]') || module.querySelector('[data-feature-panel="approved-patients"]');
    }

    if (normalizedFeatureKey === 'search-patient') {
        return module.querySelector('[data-search-patient-panel]') || module.querySelector('[data-feature-panel="search-patient"]');
    }

    return module.querySelector('[data-feature-panel="' + normalizedFeatureKey + '"]');
}

function getPatientActionNameForFeature(featureKey) {
    const normalizedFeatureKey = normalizePatientFeatureKey(featureKey);
    const actionNames = {
        'add-patient': 'Add Patient',
        'delete-patient': 'Delete Patient',
        'edit-patient': 'Edit Patient',
        'view-patient': 'View Patient',
        'search-patient': 'Search Patient',
        'patient-analytics': 'Patient Analytics',
        'pending-patients': 'Pending Patients',
        'rejected-patients': 'Rejected Patients',
        'approved-patients': 'Approved Patients'
    };

    return actionNames[normalizedFeatureKey] || '';
}

function ensurePatientFeatureVisible(module, featureKey) {
    if (!module) {
        return null;
    }

    const normalizedFeatureKey = normalizePatientFeatureKey(featureKey);
    if (!normalizedFeatureKey) {
        return null;
    }

    const workspace = module.querySelector('[data-patient-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));
    const targetPanel = module.querySelector('[data-feature-panel="' + normalizedFeatureKey + '"]');
    const targetActionName = getPatientActionNameForFeature(normalizedFeatureKey);
    const featureButtons = Array.from(module.querySelectorAll('[data-patient-planned-action]'));

    if (workspace) {
        workspace.hidden = false;
    }

    featurePanels.forEach((panel) => {
        panel.hidden = panel !== targetPanel;
    });

    if (targetActionName) {
        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.patientPlannedAction === targetActionName);
        });
    }

    return targetPanel;
}

function resolvePatientFeatureKey(form, module, submitter) {
    let panelAction = resolvePatientPanelAction(form, submitter);

    if (panelAction.startsWith('pending_patient_')) {
        return 'pending-patients';
    }

    if (panelAction.startsWith('rejected_patient_')) {
        return 'rejected-patients';
    }

    if (panelAction.startsWith('approved_patient_')) {
        return 'approved-patients';
    }

    if (panelAction === 'patient_add') {
        return 'add-patient';
    }

    if (panelAction === 'patient_delete') {
        return 'delete-patient';
    }

    if (panelAction.startsWith('patient_edit')) {
        return 'edit-patient';
    }

    if (panelAction.startsWith('patient_view')) {
        return 'view-patient';
    }

    if (panelAction.startsWith('patient_search')) {
        return 'search-patient';
    }

    const parentPanel = form.closest('[data-feature-panel]');
    if (parentPanel && String(parentPanel.dataset.featurePanel || '').trim() !== '') {
        return normalizePatientFeatureKey(parentPanel.dataset.featurePanel);
    }

    const activeButton = module ? module.querySelector('[data-patient-planned-action].is-active') : null;
    if (activeButton) {
        return normalizePatientFeatureKey(activeButton.dataset.patientPlannedAction || '');
    }

    if (form.matches('[data-patient-top-search-form]')) {
        return 'search-patient';
    }

    return '';
}

async function submitPatientFormAsync(form, submitter) {
    const currentModule = form.closest('[data-patient-management]');
    if (!currentModule || form.dataset.asyncSubmitting === 'true') {
        return;
    }

    form.dataset.asyncSubmitting = 'true';

    const panelAction = resolvePatientPanelAction(form, submitter);
    const featureKey = resolvePatientFeatureKey(form, currentModule, submitter);
    const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
    submitButtons.forEach((button) => {
        button.disabled = true;
    });

    if (submitter && 'disabled' in submitter) {
        submitter.disabled = true;
    }

    if (panelAction === 'patient_edit_select') {
        storePatientScrollTarget('edit-selected');
    }

    try {
        const method = String(form.getAttribute('method') || 'GET').trim().toUpperCase();
        const action = form.getAttribute('action') || window.location.href;
        const formData = new FormData(form);

        if (submitter && submitter.name && !formData.has(submitter.name)) {
            formData.append(submitter.name, submitter.value || '');
        }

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
        const nextModule = responseDocument.querySelector('[data-patient-management]');

        if (!response.ok || !nextModule) {
            window.location.href = response.url || action;
            return;
        }

        const replacement = document.importNode(nextModule, true);
        currentModule.replaceWith(replacement);

        syncPatientFeatureState(featureKey);
        syncPatientFlashMessages(replacement, responseDocument);
        ensurePatientFeatureVisible(replacement, featureKey);
        initializePatientManagement();
        initializePatientAsyncForms();
        initializePendingPatientUi();
        executePatientModuleScripts(replacement);

        if (featureKey !== '') {
            const targetElement = getPatientFeatureScrollTarget(replacement, featureKey);
            if (targetElement) {
                schedulePatientElementScroll(targetElement, 'start');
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

function initializePatientAsyncForms() {
    const module = document.querySelector('[data-patient-management]');
    if (!module) {
        return;
    }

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
            submitPatientFormAsync(form, submitter);
        });
    });
}

function initializePatientManagement() {
    const module = document.querySelector('[data-patient-management]');
    if (!module || module.dataset.initialized === 'true') {
        return;
    }

    module.dataset.initialized = 'true';

    const searchInput = module.querySelector('[data-patient-search-input]');
    const searchTrigger = module.querySelector('.patient-search-trigger');
    const topSearchForm = module.querySelector('[data-patient-top-search-form]');
    const patientRows = Array.from(module.querySelectorAll('[data-patient-row]'));
    const emptyState = module.querySelector('[data-patient-empty-state]');
    const featureButtons = Array.from(module.querySelectorAll('[data-patient-planned-action]'));
    const workspace = module.querySelector('[data-patient-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));
    const viewPanel = module.querySelector('#patient-view-panel');
    const selectedEditCard = module.querySelector('[data-edit-selected-card]');
    const selectedViewCard = module.querySelector('[data-view-selected-card]');
    const selectedPendingCard = module.querySelector('[data-pending-selected-card]');
    const selectedRejectedCard = module.querySelector('[data-rejected-selected-card]');
    const selectedApprovedCard = module.querySelector('[data-approved-selected-card]');
    const searchResultsPanel = module.querySelector('[data-search-patient-panel]');
    const searchPanelInput = module.querySelector('[data-search-patient-input]');
    const recordsKicker = module.querySelector('[data-records-kicker]');
    const recordsTitle = module.querySelector('[data-records-title]');
    const recordsMeta = module.querySelector('[data-records-meta]');
    const pendingScrollTarget = consumePatientScrollTarget();

    const clearActiveFeature = () => {
        featureButtons.forEach((button) => {
            button.classList.remove('is-active');
        });
    };

    const setActiveFeature = (name) => {
        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.patientPlannedAction === name);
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

    const configureRecordsPanel = (mode) => {
        if (!recordsKicker || !recordsTitle || !recordsMeta) {
            return;
        }

        if (mode === 'search') {
            recordsKicker.textContent = 'Search Patient';
            recordsTitle.textContent = 'Search Results';
            recordsMeta.textContent = 'Filtered patient records based on the current search input.';
            return;
        }

        recordsKicker.textContent = 'View Patient';
        recordsTitle.textContent = 'Patient Records Preview';
        recordsMeta.textContent = patientRows.length
            ? 'Live records loaded from current database.'
            : 'Patient table not available yet.';
    };

    const filterRows = () => {
        if (!searchInput || !patientRows.length) {
            return;
        }

        const query = searchInput.value.trim().toLowerCase();
        let visibleCount = 0;

        patientRows.forEach((row) => {
            const haystack = row.dataset.search || '';
            const matched = query === '' || haystack.includes(query);
            row.hidden = !matched;
            if (matched) {
                visibleCount += 1;
            }
        });

        if (emptyState) {
            emptyState.hidden = visibleCount !== 0;
        }
    };

    if (searchInput) {
        searchInput.addEventListener('input', filterRows);
        searchInput.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' && topSearchForm) {
                event.preventDefault();
                topSearchForm.requestSubmit();
            }
        });
    }

    if (searchTrigger) {
        searchTrigger.addEventListener('click', function() {
            if (topSearchForm) {
                return;
            }

            syncPatientFeatureState('search-patient');
            setActiveFeature('Search Patient');
            const panel = openFeaturePanel('search-patient');
            if (searchPanelInput) {
                searchPanelInput.focus();
            }
            schedulePatientElementScroll(panel || searchResultsPanel, 'start');
        });
    }

    featureButtons.forEach((button) => {
        button.addEventListener('click', function() {
            const actionName = this.dataset.patientPlannedAction || '';
            const actionKey = normalizePatientFeatureKey(actionName);
            if (actionKey !== '') {
                syncPatientFeatureState(actionKey);
            }
            setActiveFeature(actionName);

            if (actionName === 'Search Patient' && searchInput) {
                const panel = openFeaturePanel('search-patient');
                if (searchPanelInput) {
                    searchPanelInput.focus();
                } else {
                    searchInput.focus();
                }
                schedulePatientElementScroll(panel || searchResultsPanel, 'start');
                return;
            }

            if (actionName === 'View Patient') {
                const panel = openFeaturePanel('view-patient');
                configureRecordsPanel('view');
                filterRows();
                scrollPatientElementIntoView(panel || viewPanel, 'start');
                return;
            }

            if (actionName === 'Patient Analytics') {
                const panel = openFeaturePanel(actionKey);
                scrollPatientElementIntoView(panel, 'start');
                return;
            }

            const panel = openFeaturePanel(actionKey);
            if (panel) {
                scrollPatientElementIntoView(panel, 'start');
            }
        });
    });

    const initialFeatureKey = String(window.patientInitialFeature || '').trim().toLowerCase();
    if (initialFeatureKey !== '') {
        const matchingButton = featureButtons.find((button) => {
            return normalizePatientFeatureKey(button.dataset.patientPlannedAction || '') === initialFeatureKey;
        });

        if (matchingButton) {
            const actionName = matchingButton.dataset.patientPlannedAction || '';
            setActiveFeature(actionName);

            if (actionName === 'Search Patient') {
                const panel = openFeaturePanel('search-patient');
                if (searchPanelInput) {
                    searchPanelInput.focus();
                }
                schedulePatientElementScroll(panel || searchResultsPanel, 'start');
                return;
            }

            if (actionName === 'View Patient') {
                const panel = openFeaturePanel('view-patient');
                configureRecordsPanel('view');
                filterRows();
                if (selectedViewCard) {
                    schedulePatientElementScroll(selectedViewCard, 'start');
                } else {
                    schedulePatientElementScroll(panel || viewPanel, 'start');
                }
                return;
            }

            const panel = openFeaturePanel(initialFeatureKey);

            if (initialFeatureKey === 'view-patient' && selectedViewCard) {
                schedulePatientElementScroll(selectedViewCard, 'start');
                return;
            }

            if (initialFeatureKey === 'edit-patient' && selectedEditCard) {
                schedulePatientElementScroll(selectedEditCard, 'start');
                return;
            }

            if (initialFeatureKey === 'pending-patients' && selectedPendingCard) {
                schedulePatientElementScroll(selectedPendingCard, 'start');
                return;
            }

            if (initialFeatureKey === 'rejected-patients' && selectedRejectedCard) {
                schedulePatientElementScroll(selectedRejectedCard, 'start');
                return;
            }

            if (initialFeatureKey === 'approved-patients' && selectedApprovedCard) {
                schedulePatientElementScroll(selectedApprovedCard, 'start');
                return;
            }

            if (panel) {
                schedulePatientElementScroll(panel, 'start');
            }
        }
    } else {
        closeFeatureWorkspace();
    }

    if (pendingScrollTarget === 'edit-selected' && selectedEditCard) {
        ensurePatientFeatureVisible(module, 'edit-patient');
        schedulePatientElementScroll(selectedEditCard, 'start');
    }
}

function initializePendingPatientUi() {
    const pendingSelectedCard = document.querySelector('[data-pending-selected-card]');
    const rejectedSelectedCard = document.querySelector('[data-rejected-selected-card]');
    const approvedSelectedCard = document.querySelector('[data-approved-selected-card]');

    const scheduleScroll = (element) => {
        if (!element) {
            return;
        }

        scrollPatientElementIntoView(element, 'start');

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                scrollPatientElementIntoView(element, 'start');
            });
        }

        window.setTimeout(() => {
            scrollPatientElementIntoView(element, 'start');
        }, 140);
    };

    if (pendingSelectedCard) {
        const shouldAutoScroll = String(window.patientInitialFeature || '').trim().toLowerCase() === 'pending-patients'
            || !document.querySelector('[data-patient-management]');

        if (shouldAutoScroll) {
            scheduleScroll(pendingSelectedCard);
        }
    }

    if (rejectedSelectedCard) {
        const shouldAutoScroll = String(window.patientInitialFeature || '').trim().toLowerCase() === 'rejected-patients'
            || !document.querySelector('[data-patient-management]');

        if (shouldAutoScroll) {
            scheduleScroll(rejectedSelectedCard);
        }
    }

    if (approvedSelectedCard) {
        const shouldAutoScroll = String(window.patientInitialFeature || '').trim().toLowerCase() === 'approved-patients'
            || !document.querySelector('[data-patient-management]');

        if (shouldAutoScroll) {
            scheduleScroll(approvedSelectedCard);
        }
    }
}

window.initializePatientManagement = initializePatientManagement;
window.initializePatientAsyncForms = initializePatientAsyncForms;
window.initializePendingPatientUi = initializePendingPatientUi;
window.submitPatientFormAsync = submitPatientFormAsync;
