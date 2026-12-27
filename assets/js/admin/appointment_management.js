document.addEventListener('DOMContentLoaded', function() {
    initializeAppointmentManagement();
    initializeAppointmentAsyncForms();
    initializeDeleteAppointmentPreview();
});

function scrollManagedElementIntoView(element) {
    if (!element) {
        return;
    }

    if (typeof window.scrollAdminElementIntoView === 'function') {
        window.scrollAdminElementIntoView(element);
        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function scheduleManagedElementScroll(element) {
    if (!element) {
        return;
    }

    scrollManagedElementIntoView(element);

    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => {
            scrollManagedElementIntoView(element);
        });
    }

    window.setTimeout(() => {
        scrollManagedElementIntoView(element);
    }, 140);
}

function normalizeAppointmentFeatureKey(name) {
    return String(name || '').trim().toLowerCase().replace(/\s+/g, '-');
}

function syncAppointmentFeatureState(featureKey) {
    const normalizedFeatureKey = normalizeAppointmentFeatureKey(featureKey);
    window.appointmentManagementInitialFeature = normalizedFeatureKey;

    if (typeof window.syncReceptionPanelFeature === 'function') {
        window.syncReceptionPanelFeature('appointments', normalizedFeatureKey);
    }

    return normalizedFeatureKey;
}

function executeAppointmentModuleScripts(scope) {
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

function getAppointmentFlashHost(module) {
    if (!module || !module.parentNode) {
        return null;
    }

    if (module.previousElementSibling && module.previousElementSibling.matches('[data-async-flash-host="appointment"]')) {
        return module.previousElementSibling;
    }

    const existingHost = module.parentNode.querySelector('[data-async-flash-host="appointment"]');
    if (existingHost) {
        return existingHost;
    }

    const host = document.createElement('div');
    host.className = 'appointment-async-flash-host';
    host.setAttribute('data-async-flash-host', 'appointment');
    module.parentNode.insertBefore(host, module);
    return host;
}

function dismissAppointmentFlashMessage(message) {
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

function syncAppointmentFlashMessages(module, responseDocument) {
    const host = getAppointmentFlashHost(module);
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
                dismissAppointmentFlashMessage(message);
            });
        }

        window.setTimeout(() => {
            dismissAppointmentFlashMessage(message);
        }, 4000 + (index * 150));
    });
}

function resolveAppointmentFeatureKey(form, module) {
    const requestedFeatureInput = form.querySelector('input[name="requested_appointment_feature"]');
    if (requestedFeatureInput && String(requestedFeatureInput.value || '').trim() !== '') {
        return normalizeAppointmentFeatureKey(requestedFeatureInput.value);
    }

    const parentPanel = form.closest('[data-feature-panel]');
    if (parentPanel && String(parentPanel.dataset.featurePanel || '').trim() !== '') {
        return normalizeAppointmentFeatureKey(parentPanel.dataset.featurePanel);
    }

    const activeButton = module ? module.querySelector('[data-appointment-planned-action].is-active') : null;
    if (activeButton) {
        return normalizeAppointmentFeatureKey(activeButton.dataset.appointmentPlannedAction || '');
    }

    if (form.matches('[data-appointment-top-search-form]')) {
        return 'search-appointment';
    }

    return '';
}

async function submitAppointmentFormAsync(form, submitter) {
    const currentModule = form.closest('[data-appointment-management]');
    if (!currentModule || form.dataset.asyncSubmitting === 'true') {
        return;
    }

    form.dataset.asyncSubmitting = 'true';

    const featureKey = resolveAppointmentFeatureKey(form, currentModule);
    const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
    submitButtons.forEach((button) => {
        button.disabled = true;
    });

    if (submitter && 'disabled' in submitter) {
        submitter.disabled = true;
    }

    try {
        const method = String(form.getAttribute('method') || 'GET').trim().toUpperCase();
        const action = form.getAttribute('action') || window.location.href;
        const formData = new FormData(form);

        if (
            submitter &&
            submitter.name &&
            !formData.has(submitter.name)
        ) {
            formData.append(submitter.name, submitter.value || '');
        }

        let requestUrl = action;
        const fetchOptions = {
            method,
            credentials: 'same-origin',
            redirect: 'follow',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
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
        const nextModule = responseDocument.querySelector('[data-appointment-management]');

        if (!response.ok || !nextModule) {
            window.location.href = response.url || action;
            return;
        }

        const replacement = document.importNode(nextModule, true);
        currentModule.replaceWith(replacement);

        syncAppointmentFeatureState(featureKey);
        syncAppointmentFlashMessages(replacement, responseDocument);
        initializeAppointmentManagement();
        initializeAppointmentAsyncForms();
        initializeDeleteAppointmentPreview();
        executeAppointmentModuleScripts(replacement);

        if (featureKey !== '') {
            const targetPanel = replacement.querySelector('[data-feature-panel="' + featureKey + '"]');
            if (targetPanel) {
                scheduleManagedElementScroll(targetPanel);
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

function initializeAppointmentAsyncForms() {
    const module = document.querySelector('[data-appointment-management]');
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
            submitAppointmentFormAsync(form, submitter);
        });
    });
}

function initializeAppointmentManagement() {
    const module = document.querySelector('[data-appointment-management]');
    if (!module || module.dataset.initialized === 'true') {
        return;
    }

    module.dataset.initialized = 'true';

    const featureButtons = Array.from(module.querySelectorAll('[data-appointment-planned-action]'));
    const workspace = module.querySelector('[data-appointment-workspace]');
    const featurePanels = Array.from(module.querySelectorAll('[data-feature-panel]'));
    const topSearchInput = module.querySelector('[data-appointment-search-input]');

    const normalizeFeatureKey = (name) => normalizeAppointmentFeatureKey(name);

    const clearActiveFeature = () => {
        featureButtons.forEach((button) => {
            button.classList.remove('is-active');
        });
    };

    const setActiveFeature = (name) => {
        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.appointmentPlannedAction === name);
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

    const activateFeature = (actionName) => {
        const actionKey = normalizeFeatureKey(actionName);
        syncAppointmentFeatureState(actionKey);
        const panel = openFeaturePanel(actionKey);

        setActiveFeature(actionName);

        if (actionName === 'Search Appointment' && topSearchInput) {
            topSearchInput.focus();
        }

        if (panel) {
            scheduleManagedElementScroll(panel);
        }
    };

    featureButtons.forEach((button) => {
        button.addEventListener('click', function() {
            const actionName = this.dataset.appointmentPlannedAction || '';
            if (actionName === '') {
                return;
            }

            activateFeature(actionName);
        });
    });

    const initialFeatureKey = String(window.appointmentManagementInitialFeature || '').trim().toLowerCase();
    if (initialFeatureKey !== '') {
        const matchingButton = featureButtons.find((button) => {
            return normalizeFeatureKey(button.dataset.appointmentPlannedAction || '') === initialFeatureKey;
        });

        if (matchingButton) {
            activateFeature(matchingButton.dataset.appointmentPlannedAction || '');
            return;
        }
    }

    const feedbackPanel = featurePanels.find((panel) => {
        return Boolean(
            panel.querySelector('[data-auto-scroll-on-load="true"]') ||
            panel.querySelector('[data-add-appointment-feedback]') ||
            panel.querySelector('[data-delete-feedback]')
        );
    });

    if (feedbackPanel) {
        const feedbackPanelKey = String(feedbackPanel.dataset.featurePanel || '').trim().toLowerCase();
        const matchingButton = featureButtons.find((button) => {
            return normalizeFeatureKey(button.dataset.appointmentPlannedAction || '') === feedbackPanelKey;
        });

        if (matchingButton) {
            activateFeature(matchingButton.dataset.appointmentPlannedAction || '');
            return;
        }

        const panel = openFeaturePanel(feedbackPanelKey);
        if (panel) {
            syncAppointmentFeatureState(feedbackPanelKey);
            scheduleManagedElementScroll(panel);
            return;
        }
    }

    closeFeatureWorkspace();
}

function initializeDeleteAppointmentPreview() {
    const modules = Array.from(document.querySelectorAll('[data-delete-appointments-module]'));
    if (!modules.length) {
        return;
    }

    modules.forEach((module) => {
        if (module.dataset.previewInitialized === 'true') {
            return;
        }

        module.dataset.previewInitialized = 'true';

        const searchForm = module.querySelector('[data-delete-search-form]');
        const searchInput = module.querySelector('[data-delete-search-input]');
        const resetButton = module.querySelector('[data-delete-reset-search]');
        const previewCard = module.querySelector('[data-delete-preview-card]');
        const previewCloseButton = module.querySelector('[data-delete-preview-close]');
        const previewHiddenKey = module.querySelector('[data-delete-preview-key-input]');
        const previewHiddenSearch = module.querySelector('[data-delete-preview-search-input]');
        const previewSubmitButton = module.querySelector('[data-delete-preview-submit]');
        const previewSummary = module.querySelector('[data-delete-preview-summary]');
        const previewStatusBadge = module.querySelector('[data-delete-preview-status-badge]');
        const previewFields = Array.from(module.querySelectorAll('[data-preview-field]'));
        const previewTriggers = Array.from(module.querySelectorAll('[data-delete-preview-trigger]'));
        const feedbackAlert = module.querySelector('[data-delete-feedback]');
        const resultsCard = module.querySelector('[data-delete-results-card]');

        const resetPreviewFields = () => {
            previewFields.forEach((field) => {
                if ('value' in field) {
                    field.value = '';
                } else {
                    field.textContent = '';
                }
            });

            if (previewHiddenKey) {
                previewHiddenKey.value = '';
            }

            if (previewHiddenSearch) {
                previewHiddenSearch.value = '';
            }

            if (previewStatusBadge) {
                previewStatusBadge.className = 'status-badge secondary';
                previewStatusBadge.textContent = 'Not selected';
            }

            if (previewSummary) {
                previewSummary.textContent = 'Eye icon par click karke selected appointment ka full detail yahan dekho.';
            }

            if (previewSubmitButton) {
                previewSubmitButton.disabled = true;
            }
        };

        const clearSelection = () => {
            previewTriggers.forEach((trigger) => {
                trigger.classList.remove('is-active');
                trigger.setAttribute('aria-expanded', 'false');
            });

            module.querySelectorAll('[data-delete-appointment-row]').forEach((row) => {
                row.classList.remove('is-selected');
            });
        };

        const hidePreview = () => {
            clearSelection();
            resetPreviewFields();

            if (previewCard) {
                previewCard.hidden = true;
            }
        };

        const showPreview = (trigger, payload) => {
            if (!previewCard) {
                return;
            }

            clearSelection();

            previewFields.forEach((field) => {
                const fieldKey = field.dataset.previewField || '';
                const fieldValue = Object.prototype.hasOwnProperty.call(payload, fieldKey)
                    ? String(payload[fieldKey] || '')
                    : '';

                if ('value' in field) {
                    field.value = fieldValue;
                } else {
                    field.textContent = fieldValue;
                }
            });

            if (previewHiddenKey) {
                previewHiddenKey.value = String(payload.appointmentKey || '');
            }

            if (previewHiddenSearch) {
                previewHiddenSearch.value = searchInput ? String(searchInput.value || '').trim() : '';
            }

            if (previewStatusBadge) {
                previewStatusBadge.className = 'status-badge ' + String(payload.statusClass || 'secondary');
                previewStatusBadge.textContent = String(payload.statusLabel || 'Pending');
            }

            if (previewSummary) {
                previewSummary.textContent = String(payload.summaryText || 'Selected appointment details are shown below.');
            }

            if (previewSubmitButton) {
                previewSubmitButton.disabled = String(payload.appointmentKey || '').trim() === '';
            }

            const targetRow = trigger.closest('[data-delete-appointment-row]');
            if (targetRow) {
                targetRow.classList.add('is-selected');
            }

            trigger.classList.add('is-active');
            trigger.setAttribute('aria-expanded', 'true');
            previewCard.hidden = false;
            scheduleManagedElementScroll(previewCard);
        };

        previewTriggers.forEach((trigger) => {
            trigger.addEventListener('click', () => {
                const rawPayload = trigger.dataset.appointmentPayload || '{}';
                let payload = {};

                try {
                    payload = JSON.parse(rawPayload);
                } catch (error) {
                    payload = {};
                }

                const isSameTriggerActive = trigger.classList.contains('is-active') && previewCard && !previewCard.hidden;
                if (isSameTriggerActive) {
                    hidePreview();
                    return;
                }

                showPreview(trigger, payload);
            });
        });

        if (previewCloseButton) {
            previewCloseButton.addEventListener('click', () => {
                hidePreview();
            });
        }

        if (resetButton && searchInput && searchForm) {
            resetButton.addEventListener('click', () => {
                hidePreview();
                searchInput.value = '';

                if (typeof searchForm.requestSubmit === 'function') {
                    searchForm.requestSubmit();
                    return;
                }

                searchForm.submit();
            });
        }

        resetPreviewFields();

        if (module.dataset.autoScrollOnLoad === 'true') {
            const scrollTarget = feedbackAlert || resultsCard || module;
            scheduleManagedElementScroll(scrollTarget);
        }
    });
}

window.initializeAppointmentManagement = initializeAppointmentManagement;
window.initializeAppointmentAsyncForms = initializeAppointmentAsyncForms;
window.initializeDeleteAppointmentPreview = initializeDeleteAppointmentPreview;
window.submitAppointmentFormAsync = submitAppointmentFormAsync;
