(function () {
    "use strict";

    const form = document.getElementById("formConfiguracoes");
    const preferencesApi = window.FlowUpPrefs;
    if (!form) return;
    if (!preferencesApi) {
        console.error("Não foi possível carregar as configurações do FlowUp.");
        return;
    }

    const fields = {
        usuario: document.getElementById("usuario"),
        email: document.getElementById("email"),
        idioma: document.getElementById("idioma"),
        formatoData: document.getElementById("formatoData"),
        notificacaoTarefas: document.getElementById("notificacaoTarefas"),
        notificacaoMetas: document.getElementById("notificacaoMetas"),
        notificacaoMimos: document.getElementById("notificacaoMimos")
    };

    function snapshotFields() {
        return {
            usuario: fields.usuario.value,
            email: fields.email.value,
            idioma: fields.idioma.value,
            formatoData: fields.formatoData.value,
            notificacaoTarefas: fields.notificacaoTarefas.checked,
            notificacaoMetas: fields.notificacaoMetas.checked,
            notificacaoMimos: fields.notificacaoMimos.checked
        };
    }

    let savedSnapshot = null;

    function populateFields() {
        const values = preferencesApi.get();
        fields.idioma.value = values.idioma;
        fields.formatoData.value = values.formatoData;
        fields.notificacaoTarefas.checked = values.notificacaoTarefas;
        fields.notificacaoMetas.checked = values.notificacaoMetas;
        fields.notificacaoMimos.checked = values.notificacaoMimos;
    }

    populateFields();
    savedSnapshot = snapshotFields();

    function hasChanges() {
        const current = snapshotFields();
        return Object.keys(savedSnapshot).some(function (key) {
            return current[key] !== savedSnapshot[key];
        });
    }

    form.addEventListener("submit", function (event) {
        event.preventDefault();

        if (!hasChanges()) {
            if (window.FlowUpNotifications) {
                window.FlowUpNotifications.notify("Nenhuma configuração foi alterada.", {
                    type: "info",
                    title: "Nada para salvar"
                });
            }
            return;
        }

        const submitButton = form.querySelector('button[type="submit"]');
        const originalText = submitButton ? submitButton.textContent : "";
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = "Salvando...";
        }

        const formData = new FormData(form);
        formData.set(
            "notificacaoTarefas",
            fields.notificacaoTarefas.checked ? "1" : "0"
        );
        formData.set(
            "notificacaoMetas",
            fields.notificacaoMetas.checked ? "1" : "0"
        );
        formData.set(
            "notificacaoMimos",
            fields.notificacaoMimos.checked ? "1" : "0"
        );

        fetch(form.action, {
            method: "POST",
            body: formData,
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                "Accept": "application/json"
            },
            credentials: "same-origin",
            cache: "no-store"
        })
            .then(function (response) {
                return response.json().catch(function () {
                    throw new Error("Resposta inválida do servidor.");
                }).then(function (payload) {
                    if (!response.ok || !payload.ok) {
                        throw new Error(payload.mensagem || "Não foi possível salvar as configurações.");
                    }
                    return payload;
                });
            })
            .then(function (payload) {
                const dados = payload.dados || {};
                fields.usuario.value = dados.usuario;
                fields.email.value = dados.email;
                const valores = Object.assign({}, preferencesApi.get(), {
                    idioma: dados.idioma,
                    formatoData: dados.formatoData,
                    notificacaoTarefas: dados.notificacaoTarefas,
                    notificacaoMetas: dados.notificacaoMetas,
                    notificacaoMimos: dados.notificacaoMimos
                });

                preferencesApi.save(valores);
                savedSnapshot = snapshotFields();
                if (window.FlowUpDateFormat) {
                    window.FlowUpDateFormat.apply();
                }

                if (window.FlowUpNotifications) {
                    window.FlowUpNotifications.notify(payload.mensagem, {
                        type: "success",
                        title: "Configurações atualizadas"
                    });
                }
            })
            .catch(function (error) {
                console.error("Não foi possível salvar as configurações.", error);
                if (window.FlowUpNotifications) {
                    window.FlowUpNotifications.notify(error.message, {
                        type: "error",
                        title: "Não foi possível salvar"
                    });
                } else {
                    window.alert(error.message);
                }
            })
            .finally(function () {
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.textContent = originalText;
                }
            });
    });

    if (document.getElementById("configuracoesSuccess")) {
        try {
            preferencesApi.save(preferencesApi.get());
            if (window.FlowUpDateFormat) {
                window.FlowUpDateFormat.apply();
            }
        } catch (error) {
            console.error("As configurações foram salvas na sessão, mas não foi possível salvá-las neste navegador.", error);
            if (window.FlowUpNotifications) {
                window.FlowUpNotifications.notify(
                    "As configurações foram salvas na sessão, mas não foi possível lembrá-las neste navegador.",
                    { type: "error", title: "Armazenamento local indisponível" }
                );
            }
        }
    }
})();
