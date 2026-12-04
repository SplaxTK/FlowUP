(function () {
    "use strict";

    const formatSelect = document.getElementById("formatoData");
    const preferencesApi = window.FlowUpPrefs;

    function currentFormat() {
        if (preferencesApi) {
            const preference = preferencesApi.get().formatoData;
            if (preference === "br" || preference === "us") return preference;
        }

        const rootPreference = document.documentElement.dataset.formatoData;
        if (rootPreference === "br" || rootPreference === "us") return rootPreference;

        const consented = document.cookie.split(";").some(function (value) {
            return value.trim() === "flowup_consent=accepted";
        });
        if (consented) {
            try {
                const stored = window.localStorage.getItem("flowup_preferences");
                const preference = stored ? JSON.parse(stored).formatoData : null;
                if (preference === "br" || preference === "us") return preference;
            } catch (error) {
                console.error("Não foi possível ler o formato de data salvo do FlowUp.", error);
            }
        }

        return "br";
    }

    function dateParts(value) {
        const source = String(value || "").trim();
        const localDate = source.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?)?$/);
        if (localDate) {
            return {
                year: localDate[1],
                month: localDate[2],
                day: localDate[3],
                hour: localDate[4],
                minute: localDate[5]
            };
        }

        const date = new Date(source);
        if (Number.isNaN(date.getTime())) return null;

        return {
            year: String(date.getFullYear()),
            month: String(date.getMonth() + 1).padStart(2, "0"),
            day: String(date.getDate()).padStart(2, "0"),
            hour: String(date.getHours()).padStart(2, "0"),
            minute: String(date.getMinutes()).padStart(2, "0")
        };
    }

    function format(value) {
        const parts = dateParts(value);
        if (!parts) return value;

        const date = currentFormat() === "us"
            ? parts.month + "/" + parts.day + "/" + parts.year
            : parts.day + "/" + parts.month + "/" + parts.year;
        return parts.hour === undefined ? date : date + " " + parts.hour + ":" + parts.minute;
    }

    function apply() {
        document.querySelectorAll("time[datetime]").forEach(function (element) {
            const formatted = format(element.dateTime);
            if (formatted !== element.dateTime) element.textContent = formatted;
        });
    }

    if (formatSelect) {
        formatSelect.value = currentFormat();
    }

    window.FlowUpDateFormat = Object.freeze({
        format: format,
        apply: apply
    });

    apply();
})();
