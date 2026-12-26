(function () {
    "use strict";

    const addButton = document.getElementById("add-note-button");
    const modal = document.getElementById("add-note-modal");
    const form = document.getElementById("add-note-form");
    const titleInput = document.getElementById("note-title");
    const descriptionInput = document.getElementById("note-description");
    const errorMessage = document.getElementById("note-error");
    const saveButton = document.getElementById("save-note-button");
    const board = document.getElementById("mural-card");
    let previouslyFocusedElement = null;

    function openModal() {
        previouslyFocusedElement = document.activeElement;
        form.reset();
        errorMessage.hidden = true;
        modal.hidden = false;
        document.body.classList.add("modal-aberto");
        titleInput.focus();
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove("modal-aberto");
        if (previouslyFocusedElement instanceof HTMLElement) {
            previouslyFocusedElement.focus();
        }
    }

    function addNoteToBoard(note) {
        const emptyMessage = document.getElementById("mural-empty-message");
        if (emptyMessage) {
            emptyMessage.remove();
        }

        const article = document.createElement("article");
        article.className = "mural-note";

        const title = document.createElement("h2");
        title.textContent = note.titulo;
        article.appendChild(title);

        const description = document.createElement("p");
        description.textContent = note.descricao;
        article.appendChild(description);

        const createdAt = document.createElement("time");
        createdAt.dateTime = note.data_criacao;
        createdAt.textContent = new Date(note.data_criacao.replace(" ", "T")).toLocaleString("pt-BR", {
            dateStyle: "short",
            timeStyle: "short"
        });
        article.appendChild(createdAt);
        board.prepend(article);
    }

    addButton.addEventListener("click", openModal);

    modal.querySelectorAll("[data-close-note-modal]").forEach(function (element) {
        element.addEventListener("click", closeModal);
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !modal.hidden) {
            closeModal();
        }
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        errorMessage.hidden = true;
        saveButton.disabled = true;

        try {
            const response = await fetch(form.dataset.endpoint, {
                method: "POST",
                headers: {
                    "Accept": "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-Token": form.dataset.csrf
                },
                body: JSON.stringify({
                    titulo: titleInput.value.trim(),
                    descricao: descriptionInput.value.trim()
                })
            });
            const responseText = await response.text();
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (error) {
                throw new Error("O servidor não respondeu em JSON. Tente novamente.");
            }

            if (!response.ok) {
                throw new Error(typeof result.error === "string" ? result.error : "Não foi possível salvar a anotação.");
            }

            addNoteToBoard(result.note);
            closeModal();
        } catch (error) {
            errorMessage.textContent = error instanceof Error ? error.message : "Não foi possível salvar a anotação.";
            errorMessage.hidden = false;
        } finally {
            saveButton.disabled = false;
        }
    });
})();
