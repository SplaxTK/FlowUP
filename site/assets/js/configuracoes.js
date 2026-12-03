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
        idioma: document.getElementById("idioma"),
        formatoData: document.getElementById("formatoData"),
        notificacaoTarefas: document.getElementById("notificacaoTarefas"),
        notificacaoMetas: document.getElementById("notificacaoMetas"),
        notificacaoMimos: document.getElementById("notificacaoMimos")
    };

    function populateFields() {
        const values = preferencesApi.get();
        fields.idioma.value = values.idioma;
        fields.formatoData.value = values.formatoData;
        fields.notificacaoTarefas.checked = values.notificacaoTarefas;
        fields.notificacaoMetas.checked = values.notificacaoMetas;
        fields.notificacaoMimos.checked = values.notificacaoMimos;
    }

    populateFields();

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
