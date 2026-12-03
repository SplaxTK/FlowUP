(function () {
    const consentCookie = 'flowup_consent';
    const notice = document.getElementById('cookieNotice');
    const weatherWidget = document.querySelector('[data-weather-widget]');
    const weatherStatus = document.querySelector('[data-weather-status]');
    const preferencesApi = window.FlowUpPrefs;

    function readConsent() {
        const cookie = document.cookie.split(';').map(function (value) {
            return value.trim();
        }).find(function (value) {
            return value.indexOf(consentCookie + '=') === 0;
        });

        return cookie ? cookie.slice(consentCookie.length + 1) || null : null;
    }

    function showWeatherStatus(message) {
        if (!weatherStatus) return;
        weatherStatus.textContent = message;
        weatherStatus.hidden = false;
    }

    function loadWeatherWidget() {
        if (!weatherWidget) return;
        if (preferencesApi && !preferencesApi.get().clima) {
            weatherWidget.hidden = true;
            return;
        }

        weatherWidget.hidden = false;
        if (weatherStatus) weatherStatus.hidden = true;
        if (document.querySelector('script[data-weather-script]')) return;

        const script = document.createElement('script');
        script.src = 'https://elfsightcdn.com/platform.js';
        script.async = true;
        script.dataset.weatherScript = 'true';
        script.addEventListener('error', function () {
            showWeatherStatus('Não foi possível carregar o widget de clima. Tente novamente mais tarde.');
            console.error('Falha ao carregar o widget externo de clima.');
        });
        document.head.appendChild(script);
    }

    function saveConsent(value) {
        if (!['accepted', 'rejected'].includes(value)) return false;

        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = consentCookie + '=' + value + '; Max-Age=31536000; Path=/; SameSite=Lax' + secure;
        if (readConsent() !== value) {
            console.error('Não foi possível salvar a escolha de cookies do FlowUp.');
            window.alert('Não foi possível salvar sua escolha de cookies. Verifique as configurações do navegador e tente novamente.');
            return false;
        }

        try {
            if (preferencesApi) {
                preferencesApi.setConsent(value === 'accepted');
            }
        } catch (error) {
            console.error('Não foi possível atualizar as preferências locais do FlowUp.', error);
            window.alert('Não foi possível atualizar as preferências locais. Verifique as configurações de armazenamento do navegador e tente novamente.');
        }

        if (notice) notice.hidden = true;
        if (value === 'accepted') {
            loadWeatherWidget();
        } else if (weatherWidget) {
            showWeatherStatus('O widget de clima não foi carregado porque você recusou cookies.');
        }
        return true;
    }

    if (notice) {
        notice.querySelectorAll('[data-consent]').forEach(function (button) {
            button.addEventListener('click', function () {
                saveConsent(button.dataset.consent);
            });
        });
    }

    const consent = readConsent();
    if (consent === 'accepted') {
        loadWeatherWidget();
    } else if (weatherWidget && consent === 'rejected') {
        showWeatherStatus('O widget de clima não foi carregado porque você recusou cookies.');
    } else if (weatherWidget) {
        showWeatherStatus('Aceite o uso de cookies para carregar o widget de clima.');
    }

    document.querySelectorAll('[data-voltar-anterior]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            const fallback = new URL(link.href, window.location.href);
            const previousPage = document.referrer ? new URL(document.referrer) : null;
            if (previousPage && previousPage.origin === window.location.origin) {
                event.preventDefault();
                if (window.history.length > 1) {
                    window.history.back();
                } else {
                    window.location.assign(previousPage.href);
                }
            } else {
                link.href = fallback.href;
            }
        });
    });

    if (!preferencesApi) return;

    const preferenceDefaults = preferencesApi.defaults;

    function applyHomePreferences(values) {
        document.querySelectorAll('[data-preferencia-inicio]').forEach(function (element) {
            const preference = element.dataset.preferenciaInicio;
            element.hidden = typeof values[preference] === 'boolean' && !values[preference];
        });

        document.querySelectorAll('.cards-grid, .bottom-grid').forEach(function (section) {
            const contentBlocks = Array.from(section.children).filter(function (element) {
                return element.hasAttribute('data-preferencia-inicio');
            });
            section.hidden = contentBlocks.length > 0 && contentBlocks.every(function (element) {
                return element.hidden;
            });
        });
    }

    const saved = preferencesApi.get();
    applyHomePreferences(saved);

    const form = document.querySelector('.personalizar-content form');
    if (!form) return;

    const theme = form.querySelector('[name="tema"]');
    const themeButton = document.getElementById('themeToggle');
    const densityInputs = form.querySelectorAll('input[name="densidade"]');
    const fontSizeInputs = form.querySelectorAll('input[name="fonte"]');
    const bold = form.querySelector('[name="negrito"]');
    const colorInputs = form.querySelectorAll('input[name="cor"]');
    const homeInputs = {
        calendario: form.querySelector('[name="calendario"]'),
        tarefas: form.querySelector('[name="tarefas"]'),
        resumo: form.querySelector('[name="resumo"]'),
        planejamento: form.querySelector('[name="planejamento"]'),
        clima: form.querySelector('[name="clima"]'),
        pontos: form.querySelector('[name="pontos"]')
    };
    const restoreButton = document.getElementById('btnCancelar');
    const restoreModal = document.getElementById('restoreModal');
    const confirmRestore = document.getElementById('confirmRestore');
    const message = document.getElementById('preferencesMessage');
    const manageCookies = document.getElementById('manageCookies');
    const unsavedModal = document.getElementById('unsavedPreferencesModal');
    const stayButton = document.getElementById('stayOnPreferences');
    const leaveButton = document.getElementById('leavePreferences');
    let savedValues = preferencesApi.get();
    let pendingLeave = null;
    let leaveTrigger = null;
    let leavingPage = false;

    function formValues() {
        const selectedColor = form.querySelector('input[name="cor"]:checked');
        const selectedDensity = form.querySelector('input[name="densidade"]:checked');
        const selectedFontSize = form.querySelector('input[name="fonte"]:checked');
        const values = Object.assign({}, preferencesApi.get(), {
            tema: theme.value,
            cor: selectedColor ? selectedColor.value : preferenceDefaults.cor,
            densidade: selectedDensity ? selectedDensity.value : preferenceDefaults.densidade,
            fonte: selectedFontSize ? selectedFontSize.value : preferenceDefaults.fonte,
            negrito: bold.checked
        });
        Object.keys(homeInputs).forEach(function (key) {
            values[key] = homeInputs[key].checked;
        });
        return values;
    }

    function updateThemeButton(value) {
        if (!themeButton) return;
        themeButton.dataset.tema = value;
        themeButton.setAttribute(
            'aria-label',
            value === 'escuro' ? 'Tema escuro ativo. Clique para o tema claro' : 'Tema claro ativo. Clique para o tema escuro'
        );
    }

    function setFormValues(values) {
        theme.value = values.tema;
        updateThemeButton(values.tema);
        densityInputs.forEach(function (input) {
            input.checked = input.value === values.densidade;
        });
        fontSizeInputs.forEach(function (input) {
            input.checked = input.value === values.fonte;
        });
        bold.checked = values.negrito;
        colorInputs.forEach(function (input) {
            input.checked = input.value === values.cor;
        });
        Object.keys(homeInputs).forEach(function (key) {
            homeInputs[key].checked = values[key];
        });
        preferencesApi.apply(values);
    }

    function preferencesAreDirty() {
        return JSON.stringify(formValues()) !== JSON.stringify(savedValues);
    }

    function showMessage(text, kind) {
        if (window.FlowUpNotifications) {
            window.FlowUpNotifications.notify(text, {
                type: kind === 'error' ? 'error' : 'success',
                title: kind === 'error' ? 'Erro ao salvar personalizações' : 'Personalizações alteradas'
            });
            if (message) message.hidden = true;
            return;
        }
        if (!message) return;
        message.textContent = text;
        message.className = 'preferences-message ' + kind;
        message.hidden = false;
    }

    function saveValues(values, savedText, temporaryText) {
        try {
            const updated = preferencesApi.save(values);
            setFormValues(updated);
            applyHomePreferences(updated);
            savedValues = updated;
            const feedback = preferencesApi.hasConsent() ? savedText : temporaryText;
            showMessage(feedback, 'success');
        } catch (error) {
            console.error('Não foi possível salvar as preferências locais do FlowUp.', error);
            showMessage('Não foi possível salvar as preferências. Verifique o armazenamento do navegador e tente novamente.', 'error');
        }
    }

    function closeRestoreModal() {
        if (!restoreModal) return;
        restoreModal.hidden = true;
        document.body.classList.remove('modal-aberto');
        if (restoreButton) restoreButton.focus();
    }

    function closeUnsavedModal() {
        if (!unsavedModal) return;
        unsavedModal.hidden = true;
        document.body.classList.remove('modal-aberto');
        pendingLeave = null;
        if (leaveTrigger) leaveTrigger.focus();
        leaveTrigger = null;
    }

    function requestLeave(action, trigger) {
        if (!preferencesAreDirty()) {
            action();
            return;
        }

        pendingLeave = action;
        leaveTrigger = trigger || document.activeElement;
        unsavedModal.hidden = false;
        document.body.classList.add('modal-aberto');
        stayButton.focus();
    }

    setFormValues(saved);

    if (themeButton) {
        themeButton.addEventListener('click', function () {
            theme.value = theme.value === 'escuro' ? 'claro' : 'escuro';
            updateThemeButton(theme.value);
            preferencesApi.apply(formValues());
        });
    }

    form.addEventListener('change', function () {
        preferencesApi.apply(formValues());
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        saveValues(
            formValues(),
            'Configurações salvas com sucesso.',
            'Configurações aplicadas nesta visita. Aceite os cookies para salvá-las.'
        );
    });

    if (restoreButton && restoreModal) {
        restoreButton.addEventListener('click', function () {
            restoreModal.hidden = false;
            document.body.classList.add('modal-aberto');
            restoreModal.querySelector('[data-close-restore]').focus();
        });

        restoreModal.querySelectorAll('[data-close-restore]').forEach(function (element) {
            element.addEventListener('click', closeRestoreModal);
        });

        if (confirmRestore) {
            confirmRestore.addEventListener('click', function () {
                closeRestoreModal();
                saveValues(
                    Object.assign({}, preferenceDefaults, {
                        idioma: savedValues.idioma,
                        formatoData: savedValues.formatoData,
                        notificacaoTarefas: savedValues.notificacaoTarefas,
                        notificacaoMetas: savedValues.notificacaoMetas,
                        notificacaoMimos: savedValues.notificacaoMimos
                    }),
                    'Personalizações restauradas com sucesso.',
                    'Personalizações restauradas nesta visita. Aceite os cookies para salvá-las.'
                );
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !restoreModal.hidden) {
                closeRestoreModal();
            } else if (event.key === 'Escape' && unsavedModal && !unsavedModal.hidden) {
                closeUnsavedModal();
            }
        });
    }

    if (unsavedModal && stayButton && leaveButton) {
        stayButton.addEventListener('click', function () {
            closeUnsavedModal();
            document.body.classList.remove('modal-aberto');
        });

        leaveButton.addEventListener('click', function () {
            const action = pendingLeave;
            closeUnsavedModal();
            document.body.classList.remove('modal-aberto');
            if (action) {
                leavingPage = true;
                preferencesApi.apply(savedValues);
                action();
            }
        });

        document.addEventListener('click', function (event) {
            const link = event.target.closest('a[href]');
            if (!link || event.defaultPrevented || event.button !== 0 ||
                event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
                (link.target && link.target !== '_self') || link.hasAttribute('download')) {
                return;
            }

            const destination = link.href;
            if (destination === window.location.href || !preferencesAreDirty()) return;

            event.preventDefault();
            requestLeave(function () {
                window.location.assign(destination);
            }, link);
        });

        window.addEventListener('beforeunload', function (event) {
            if (!leavingPage && preferencesAreDirty()) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }

    if (manageCookies) {
        manageCookies.addEventListener('click', function () {
            requestLeave(function () {
                document.cookie = consentCookie + '=; Max-Age=0; Path=/; SameSite=Lax';
                if (readConsent() !== null) {
                    console.error('Não foi possível reabrir as opções de cookies.');
                    window.alert('Não foi possível abrir as opções de cookies. Verifique as configurações do navegador e tente novamente.');
                    leavingPage = false;
                    return;
                }
                window.location.reload();
            }, manageCookies);
        });
    }
})();
