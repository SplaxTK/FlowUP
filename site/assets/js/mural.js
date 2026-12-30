(function () {
    "use strict";

    const addButton = document.getElementById("add-note-button");
    const modal = document.getElementById("add-note-modal");
    const form = document.getElementById("add-note-form");
    const titleInput = document.getElementById("note-title");
    const descriptionInput = document.getElementById("note-description");
    const reminderEnabled = document.getElementById("note-reminder-enabled");
    const reminderStatus = document.getElementById("note-reminder-status");
    const reminderOptions = document.getElementById("note-reminder-options");
    const reminderMode = document.getElementById("note-reminder-mode");
    const reminderAt = document.getElementById("note-reminder-at");
    const reminderBefore = document.getElementById("note-reminder-before");
    const reminderEndMode = document.getElementById("note-reminder-end-mode");
    const reminderEndAt = document.getElementById("note-reminder-end-at");
    const reminderScheduleField = document.getElementById("note-reminder-schedule-field");
    const reminderBeforeField = document.getElementById("note-reminder-before-field");
    const reminderEndField = document.getElementById("note-reminder-end-field");
    const reminderEndDateField = document.getElementById("note-reminder-end-date-field");
    const colorPicker = document.getElementById("note-color-picker");
    const colorInput = document.getElementById("note-color");
    const colorTrigger = document.getElementById("note-color-trigger");
    const colorPalette = document.getElementById("note-color-palette");
    const noteColors = JSON.parse(colorPicker.dataset.colors);
    const errorMessage = document.getElementById("note-error");
    const saveButton = document.getElementById("save-note-button");
    const board = document.getElementById("mural-card");
    const confirmModal = document.getElementById("mural-confirm-modal");
    const confirmCancel = document.getElementById("mural-confirm-cancel");
    const confirmAccept = document.getElementById("mural-confirm-accept");
    const unsavedModal = document.getElementById("mural-unsaved-modal");
    const stayEditingButton = document.getElementById("mural-stay-editing");
    const leaveUnsavedButton = document.getElementById("mural-leave-unsaved");
    let previouslyFocusedElement = null;
    let editingNoteId = null;
    let initialFormValues = null;
    let pendingDeleteAction = null;
    let pendingConfirmTrigger = null;
    let pendingLeaveAction = null;
    let leaveTrigger = null;
    let pendingLeaveNavigates = false;
    let leavingPage = false;
    const pushToggle = document.getElementById("mural-push-toggle");
    const pushStatus = document.getElementById("mural-push-status");
    const pushErrorMessage = "Ainda não implementado para esse dispositivo";
    let pushRegistration = null;
    let pushSubscription = null;

    function setPushStatus(message) {
        if (pushStatus) pushStatus.textContent = message;
    }

    function updatePushButton() {
        if (!pushToggle) return;
        const enabled = Boolean(pushSubscription);
        pushToggle.setAttribute("aria-label", enabled ? "Desativar notificações" : "Ativar notificações");
        pushToggle.setAttribute("aria-pressed", enabled ? "true" : "false");
        pushToggle.classList.toggle("is-enabled", enabled);
    }

    async function postPushAction(action, subscription) {
        const response = await fetch(pushToggle.dataset.endpoint, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": pushToggle.dataset.csrf
            },
            body: JSON.stringify({
                action: action,
                subscription: subscription,
                endpoint: subscription ? undefined : pushSubscription.endpoint
            })
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Não foi possível atualizar as notificações.");
        return result;
    }

    if (pushToggle && pushStatus) {
        if (!("Notification" in window) || !("serviceWorker" in navigator) || !("PushManager" in window)) {
            pushToggle.disabled = true;
            setPushStatus(pushErrorMessage);
        } else if (!window.isSecureContext) {
            pushToggle.disabled = true;
            setPushStatus(pushErrorMessage);
        } else {
            pushToggle.disabled = true;
            navigator.serviceWorker.register(new URL("push-worker.js", window.location.href), {
                scope: new URL("./", window.location.href).pathname
            }).then(async function (registration) {
                pushRegistration = registration;
                pushSubscription = await registration.pushManager.getSubscription();
                updatePushButton();
                setPushStatus(pushSubscription ? "Notificações ligadas" : "Notificações desligadas");
                pushToggle.disabled = false;
            }).catch(function (error) {
                console.error("Não foi possível preparar as notificações push do FlowUp.", error);
                setPushStatus(pushErrorMessage);
            });

            pushToggle.addEventListener("click", async function () {
                pushToggle.disabled = true;
                try {
                    if (pushSubscription) {
                        await postPushAction("unsubscribe", null);
                        await pushSubscription.unsubscribe();
                        pushSubscription = null;
                        updatePushButton();
                        setPushStatus("Notificações desligadas");
                        return;
                    }

                    const permission = Notification.permission === "granted"
                        ? "granted"
                        : await Notification.requestPermission();
                    if (permission !== "granted") {
                        setPushStatus(pushErrorMessage);
                        return;
                    }

                    const keyResponse = await fetch(pushToggle.dataset.endpoint + "?action=public-key", {
                        credentials: "same-origin",
                        cache: "no-store"
                    });
                    const keyResult = await keyResponse.json();
                    if (!keyResponse.ok) throw new Error(keyResult.error || "O servidor não está pronto para notificações push.");

                    if (!pushRegistration) {
                        pushRegistration = await navigator.serviceWorker.ready;
                    }
                    pushSubscription = await pushRegistration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(keyResult.publicKey)
                    });

                    try {
                        await postPushAction("subscribe", pushSubscription.toJSON());
                    } catch (error) {
                        await pushSubscription.unsubscribe();
                        pushSubscription = null;
                        throw error;
                    }

                    updatePushButton();
                    setPushStatus("Notificações ligadas");
                } catch (error) {
                    console.error("Não foi possível atualizar as notificações push do FlowUp.", error);
                    setPushStatus(pushErrorMessage);
                } finally {
                    pushToggle.disabled = false;
                }
            });
        }
    }

    function urlBase64ToUint8Array(value) {
        const padding = "=".repeat((4 - value.length % 4) % 4);
        const base64 = (value + padding).replace(/-/g, "+").replace(/_/g, "/");
        const raw = window.atob(base64);
        return Uint8Array.from(raw, function (character) { return character.charCodeAt(0); });
    }

    function formValues() {
        return {
            titulo: titleInput.value,
            descricao: descriptionInput.value,
            reminderEnabled: reminderEnabled.checked,
            reminderMode: reminderMode.value,
            reminderAt: reminderAt.value,
            reminderBefore: reminderBefore.value,
            reminderEndMode: reminderEndMode.value,
            reminderEndAt: reminderEndAt.value,
            cor: colorInput.value
        };
    }

    function formIsDirty() {
        return initialFormValues !== null && JSON.stringify(formValues()) !== JSON.stringify(initialFormValues);
    }

    function setReminderFields(reminder) {
        const config = reminder || { enabled: false, mode: "none" };
        reminderEnabled.checked = config.enabled === true;
        reminderMode.value = config.enabled === true ? (config.mode || "hourly") : "hourly";
        reminderAt.value = config.scheduledAt || "";
        reminderBefore.value = String(config.beforeMinutes || 15);
        reminderEndMode.value = config.endMode || "disabled";
        reminderEndAt.value = config.endsAt || "";
        updateReminderVisibility();
    }

    function updateReminderVisibility() {
        const enabled = reminderEnabled.checked;
        const mode = reminderMode.value;
        reminderOptions.hidden = !enabled;
        reminderStatus.textContent = enabled ? "ON" : "OFF";
        reminderStatus.classList.toggle("is-on", enabled);
        reminderScheduleField.hidden = !enabled || mode === "none";
        reminderBeforeField.hidden = !enabled || mode !== "before";
        reminderEndField.hidden = !enabled || mode !== "hourly";
        reminderEndDateField.hidden = !enabled || mode !== "hourly" || reminderEndMode.value !== "date";
        reminderAt.required = enabled && mode !== "none";
        reminderEndAt.required = enabled && mode === "hourly" && reminderEndMode.value === "date";
    }

    function reminderValues() {
        return {
            enabled: reminderEnabled.checked,
            mode: reminderMode.value,
            scheduledAt: reminderAt.value,
            beforeMinutes: Number(reminderBefore.value),
            endMode: reminderEndMode.value,
            endsAt: reminderEndAt.value
        };
    }

    function setNoteColor(color) {
        colorInput.value = color;
        colorTrigger.style.setProperty("--note-color", color);
        colorPalette.querySelectorAll("[data-note-color]").forEach(function (button) {
            button.setAttribute("aria-pressed", String(button.dataset.noteColor === color));
        });
    }

    function randomizeNoteRotation(article) {
        const magnitude = 0.6 + Math.random() * 1.8;
        const direction = Math.random() < 0.5 ? -1 : 1;
        article.style.setProperty("--mural-note-rotation", (magnitude * direction).toFixed(2) + "deg");
    }

    function closeColorPalette(restoreFocus) {
        colorPalette.hidden = true;
        colorTrigger.setAttribute("aria-expanded", "false");
        if (restoreFocus) {
            colorTrigger.focus();
        }
    }

    noteColors.forEach(function (color) {
        const option = document.createElement("button");
        option.className = "mural-note-color-option";
        option.type = "button";
        option.dataset.noteColor = color;
        option.style.backgroundColor = color;
        option.setAttribute("aria-label", "Selecionar cor " + color);
        option.setAttribute("aria-pressed", "false");
        colorPalette.appendChild(option);
    });

    colorTrigger.addEventListener("click", function () {
        const opening = colorPalette.hidden;
        colorPalette.hidden = !opening;
        colorTrigger.setAttribute("aria-expanded", String(opening));
        if (opening) {
            const selectedOption = colorPalette.querySelector('[data-note-color="' + colorInput.value + '"]');
            if (selectedOption) {
                selectedOption.focus();
            }
        }
    });

    colorPalette.addEventListener("click", function (event) {
        const option = event.target.closest("[data-note-color]");
        if (!option) {
            return;
        }
        setNoteColor(option.dataset.noteColor);
        closeColorPalette(true);
    });

    document.addEventListener("click", function (event) {
        if (!colorPicker.contains(event.target)) {
            closeColorPalette(false);
        }
    });

    function openModal(note, trigger) {
        previouslyFocusedElement = trigger || document.activeElement;
        form.reset();
        errorMessage.hidden = true;
        closeColorPalette(false);
        editingNoteId = note ? note.id : null;
        document.getElementById("add-note-title").textContent = note ? "Editar anotação" : "Nova anotação";
        saveButton.textContent = note ? "Salvar alterações" : "Salvar anotação";
        if (note) {
            titleInput.value = note.titulo;
            descriptionInput.value = note.descricao;
        }
        setNoteColor(note ? note.cor : colorInput.defaultValue);
        setReminderFields(note ? note.reminder : null);
        initialFormValues = formValues();
        modal.hidden = false;
        document.body.classList.add("modal-aberto");
        titleInput.focus();
    }

    function closeModal(focusTarget) {
        modal.hidden = true;
        document.body.classList.remove("modal-aberto");
        closeColorPalette(false);
        initialFormValues = null;
        const target = focusTarget || previouslyFocusedElement;
        if (target instanceof HTMLElement && target.isConnected) {
            target.focus();
        }
    }

    function createNoteElement(note) {
        const article = document.createElement("article");
        article.className = "mural-note";
        article.dataset.noteId = note.id_nota;
        article.dataset.noteColor = note.cor || colorInput.defaultValue;
        article.dataset.noteReminder = JSON.stringify(note.reminder || { enabled: false, mode: "none" });
        article.style.setProperty("--mural-note-color", article.dataset.noteColor);
        randomizeNoteRotation(article);

        const actions = document.createElement("div");
        actions.className = "mural-note-actions";
        [
            { action: "edit", label: "Editar anotação", icon: "edit-icon.png" },
            { action: "delete", label: "Excluir anotação", icon: "trash-icon.png" }
        ].forEach(function (item) {
            const button = document.createElement("button");
            button.className = "mural-note-action";
            button.type = "button";
            button.dataset.noteAction = item.action;
            button.setAttribute("aria-label", item.label);

            const icon = document.createElement("img");
            icon.src = "assets/img/icons/" + item.icon;
            icon.alt = "";
            icon.setAttribute("aria-hidden", "true");
            button.appendChild(icon);
            actions.appendChild(button);
        });
        article.appendChild(actions);

        const title = document.createElement("h2");
        title.textContent = note.titulo;
        article.appendChild(title);

        const description = document.createElement("p");
        description.textContent = note.descricao;
        article.appendChild(description);

        appendReminderInfo(article, note.reminder);

        const createdAt = document.createElement("time");
        createdAt.dateTime = note.data_criacao;
        createdAt.textContent = "Criado em: " + new Date(note.data_criacao.replace(" ", "T")).toLocaleString("pt-BR", {
            dateStyle: "short",
            timeStyle: "short"
        });
        article.appendChild(createdAt);
        return article;
    }

    board.querySelectorAll(".mural-note").forEach(randomizeNoteRotation);

    function appendReminderInfo(article, reminder) {
        const hasReminder = reminder && reminder.enabled === true && reminder.mode !== "none";
        const info = document.createElement("div");
        info.className = "mural-note-reminder";

        if (hasReminder && reminder.scheduledAt) {
            const [date, time] = reminder.scheduledAt.split("T");
            const [year, month, day] = date.split("-");
            const scheduledAt = document.createElement("time");
            scheduledAt.dateTime = reminder.scheduledAt;
            scheduledAt.textContent = "Agendado em: " + day + "/" + month + "/" + year + " às " + time;
            info.appendChild(scheduledAt);
        }

        const status = document.createElement("span");
        status.className = "mural-note-reminder-status " + (hasReminder ? "has-reminder" : "no-reminder");
        status.setAttribute("aria-label", hasReminder ? "Aviso ativo" : "Sem aviso");
        status.title = hasReminder ? "Aviso ativo" : "Sem aviso";
        const icon = document.createElement("img");
        icon.src = "assets/img/icons/bell-notfi-icon.png";
        icon.alt = "";
        icon.setAttribute("aria-hidden", "true");
        status.appendChild(icon);
        info.appendChild(status);
        article.appendChild(info);
    }

    function addNoteToBoard(note) {
        const emptyMessage = document.getElementById("mural-empty-message");
        if (emptyMessage) {
            emptyMessage.remove();
        }

        const article = createNoteElement(note);
        board.prepend(article);
        return article;
    }

    addButton.addEventListener("click", function () {
        openModal(null, addButton);
    });
    reminderEnabled.addEventListener("change", updateReminderVisibility);
    reminderMode.addEventListener("change", updateReminderVisibility);
    reminderEndMode.addEventListener("change", updateReminderVisibility);

    board.addEventListener("click", function (event) {
        const button = event.target.closest("[data-note-action]");
        if (!button) {
            return;
        }
        const article = button.closest(".mural-note");
        if (!article) {
            return;
        }

        const note = {
            id: article.dataset.noteId,
            titulo: article.querySelector("h2").textContent,
            descricao: article.querySelector("p").innerText,
            cor: article.dataset.noteColor || colorInput.defaultValue,
            reminder: JSON.parse(article.dataset.noteReminder || '{"enabled":false,"mode":"none"}')
        };
        if (button.dataset.noteAction === "edit") {
            openModal(note, button);
            return;
        }
        if (button.dataset.noteAction !== "delete") {
            return;
        }

        openConfirm(
            "Excluir anotação?",
            "A anotação será removida permanentemente. Deseja continuar?",
            button,
            function () {
                deleteNote(note, article, button);
            }
        );
    });

    modal.querySelectorAll("[data-close-note-modal]").forEach(function (element) {
        element.addEventListener("click", function () {
            requestModalClose();
        });
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !colorPalette.hidden) {
            closeColorPalette(true);
        } else if (event.key === "Escape" && !confirmModal.hidden) {
            closeConfirm();
        } else if (event.key === "Escape" && !unsavedModal.hidden) {
            closeUnsavedModal();
        } else if (event.key === "Escape" && !modal.hidden) {
            requestModalClose();
        }
    });

    confirmCancel.addEventListener("click", function () {
        closeConfirm();
    });

    confirmAccept.addEventListener("click", function () {
        const action = pendingDeleteAction;
        closeConfirm(false);
        if (action) {
            action();
        }
    });

    stayEditingButton.addEventListener("click", function () {
        closeUnsavedModal();
    });

    leaveUnsavedButton.addEventListener("click", function () {
        const action = pendingLeaveAction;
        const shouldNavigate = pendingLeaveNavigates;
        closeUnsavedModal(false);
        if (shouldNavigate) {
            leavingPage = true;
        }
        if (action) {
            action();
        }
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        errorMessage.hidden = true;
        saveButton.disabled = true;

        try {
            const result = await request({
                action: editingNoteId ? "update" : "create",
                id_nota: editingNoteId,
                titulo: titleInput.value.trim(),
                descricao: descriptionInput.value.trim(),
                cor: colorInput.value,
                reminder: reminderValues()
            });
            const savedNote = editingNoteId
                ? createNoteElement(result.note)
                : addNoteToBoard(result.note);
            if (editingNoteId) {
                const currentNote = board.querySelector('[data-note-id="' + editingNoteId + '"]');
                if (!currentNote) {
                    throw new Error("A anotação não está mais no quadro. Atualize a página e tente novamente.");
                }
                savedNote.style.setProperty(
                    "--mural-note-rotation",
                    currentNote.style.getPropertyValue("--mural-note-rotation")
                );
                currentNote.replaceWith(savedNote);
            }
            closeModal(editingNoteId ? savedNote.querySelector('[data-note-action="edit"]') : addButton);
        } catch (error) {
            errorMessage.textContent = error instanceof Error ? error.message : "Não foi possível salvar a anotação.";
            errorMessage.hidden = false;
        } finally {
            saveButton.disabled = false;
        }
    });

    document.addEventListener("click", function (event) {
        const link = event.target.closest("a[href]");
        if (!link || modal.hidden || !formIsDirty() || event.defaultPrevented ||
            event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
            (link.target && link.target !== "_self") || link.hasAttribute("download")) {
            return;
        }

        const destination = link.href;
        if (destination === window.location.href) {
            return;
        }

        event.preventDefault();
        requestLeave(function () {
            window.location.assign(destination);
        }, link, true);
    });

    window.addEventListener("beforeunload", function (event) {
        if (!leavingPage && !modal.hidden && formIsDirty()) {
            event.preventDefault();
            event.returnValue = "";
        }
    });

    async function request(payload) {
        const response = await fetch(form.dataset.endpoint, {
            method: "POST",
            headers: {
                "Accept": "application/json",
                "Content-Type": "application/json",
                "X-CSRF-Token": form.dataset.csrf
            },
            body: JSON.stringify(payload)
        });
        const responseText = await response.text();
        let result;
        try {
            result = JSON.parse(responseText);
        } catch (error) {
            throw new Error("O servidor não respondeu em JSON. Tente novamente.");
        }

        if (!response.ok) {
            throw new Error(typeof result.error === "string" ? result.error : "Não foi possível concluir a solicitação.");
        }
        return result;
    }

    function notify(message, isError) {
        if (window.FlowUpNotifications) {
            window.FlowUpNotifications.notify(message, {
                type: isError ? "error" : "success",
                title: isError ? "Erro no mural" : "Mural atualizado"
            });
            return;
        }
        window.alert(message);
    }

    function openConfirm(title, message, trigger, action) {
        document.getElementById("mural-confirm-title").textContent = title;
        document.getElementById("mural-confirm-message").textContent = message;
        pendingConfirmTrigger = trigger;
        pendingDeleteAction = action;
        confirmModal.hidden = false;
        document.body.classList.add("modal-aberto");
        confirmCancel.focus();
    }

    function closeConfirm(restoreFocus) {
        confirmModal.hidden = true;
        document.body.classList.remove("modal-aberto");
        pendingDeleteAction = null;
        const target = pendingConfirmTrigger;
        pendingConfirmTrigger = null;
        if (restoreFocus !== false && target instanceof HTMLElement && target.isConnected) {
            target.focus();
        }
    }

    function requestModalClose() {
        requestLeave(function () {
            closeModal();
        }, previouslyFocusedElement);
    }

    function closeUnsavedModal(restoreFocus) {
        unsavedModal.hidden = true;
        pendingLeaveAction = null;
        pendingLeaveNavigates = false;
        const target = leaveTrigger;
        leaveTrigger = null;
        if (restoreFocus !== false && target instanceof HTMLElement && target.isConnected) {
            target.focus();
        }
    }

    function requestLeave(action, trigger, navigates) {
        if (!formIsDirty()) {
            action();
            return;
        }

        pendingLeaveAction = action;
        pendingLeaveNavigates = navigates === true;
        leaveTrigger = modal.contains(trigger) ? trigger : titleInput;
        unsavedModal.hidden = false;
        stayEditingButton.focus();
    }

    async function deleteNote(note, article, trigger) {
        confirmAccept.disabled = true;
        try {
            await request({ action: "delete", id_nota: note.id });
            article.remove();
            const remainingNote = board.querySelector(".mural-note");
            if (!remainingNote) {
                const emptyMessage = document.createElement("p");
                emptyMessage.className = "mural-empty-message";
                emptyMessage.id = "mural-empty-message";
                emptyMessage.textContent = "Seu quadro ainda está vazio. Adicione uma anotação.";
                board.appendChild(emptyMessage);
                addButton.focus();
            } else {
                remainingNote.querySelector('[data-note-action="edit"]').focus();
            }
            notify("Anotação excluída.", false);
        } catch (error) {
            notify(error instanceof Error ? error.message : "Não foi possível excluir a anotação.", true);
            if (trigger.isConnected) {
                trigger.focus();
            }
        } finally {
            confirmAccept.disabled = false;
        }
    }
})();
