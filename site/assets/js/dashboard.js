(function () {
    const dashboard = document.querySelector('.app-shell');
    const editDashboardButton = document.getElementById('editDashboardButton');
    const cardContainers = Array.from(document.querySelectorAll('#cardsGrid, #bottomGrid'));

    if (!dashboard || !editDashboardButton) return;

    let draggedCard = null;
    let layoutBeforeDrag = null;
    let savePending = false;

    function getLayout() {
        return cardContainers.reduce(function (layout, container) {
            layout[container.id === 'cardsGrid' ? 'cards-grid' : 'bottom-grid'] =
                Array.from(container.children)
                    .filter(function (card) {
                        return card.hasAttribute('data-card-id');
                    })
                    .map(function (card) {
                        return card.dataset.cardId;
                    });
            return layout;
        }, {});
    }

    function restoreLayout(layout) {
        Object.keys(layout).forEach(function (key) {
            const containerId = key === 'cards-grid' ? 'cardsGrid' : 'bottomGrid';
            const container = document.getElementById(containerId);
            if (!container) return;

            layout[key].forEach(function (cardId) {
                const card = document.querySelector('[data-card-id="' + cardId + '"]');
                if (card) container.appendChild(card);
            });
        });
    }

    function saveLayout(layout, previousLayout) {
        savePending = true;
        const body = new URLSearchParams({
            salvar_layout: '1',
            layout: JSON.stringify(layout)
        });

        fetch(window.location.pathname, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: body.toString()
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('A resposta do servidor foi ' + response.status + '.');
            }
            return response.json();
        }).then(function (result) {
            if (!result || result.status !== 'ok') {
                throw new Error('O servidor não confirmou o salvamento do layout.');
            }
        }).catch(function (error) {
            console.error('Não foi possível salvar a ordem dos cards do dashboard.', error);
            restoreLayout(previousLayout);
            window.alert('Não foi possível salvar a ordem dos cards. Tente novamente.');
        }).then(function () {
            savePending = false;
        });
    }

    function setEditMode(enabled) {
        dashboard.classList.toggle('modo-edicao', enabled);
        editDashboardButton.setAttribute('aria-pressed', String(enabled));
        editDashboardButton.setAttribute(
            'aria-label',
            enabled ? 'Sair do modo de edição' : 'Editar dashboard'
        );
        editDashboardButton.title = enabled ? 'Sair do modo de edição' : 'Editar dashboard';

        cardContainers.forEach(function (container) {
            Array.from(container.children).forEach(function (card) {
                if (card.hasAttribute('data-card-id')) {
                    card.draggable = enabled;
                }
            });
        });
    }

    editDashboardButton.addEventListener('click', function () {
        const modoEdicao = editDashboardButton.getAttribute('aria-pressed') !== 'true';
        setEditMode(modoEdicao);
    });

    cardContainers.forEach(function (container) {
        container.addEventListener('dragstart', function (event) {
            const card = event.target.closest('[data-card-id]');
            if (!card || !dashboard.classList.contains('modo-edicao') || savePending) {
                event.preventDefault();
                return;
            }

            draggedCard = card;
            layoutBeforeDrag = getLayout();
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.cardId);
            card.classList.add('dragging');
        });

        container.addEventListener('dragover', function (event) {
            if (!draggedCard || !dashboard.classList.contains('modo-edicao')) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';

            const target = event.target.closest('[data-card-id]');
            if (!target || target === draggedCard || target.parentElement !== container) {
                if (!target && draggedCard.parentElement !== container) {
                    container.appendChild(draggedCard);
                }
                return;
            }

            const bounds = target.getBoundingClientRect();
            const deltaX = event.clientX - (bounds.left + bounds.width / 2);
            const deltaY = event.clientY - (bounds.top + bounds.height / 2);
            const insertAfter = Math.abs(deltaX) > Math.abs(deltaY)
                ? deltaX > 0
                : deltaY > 0;
            const reference = insertAfter ? target.nextElementSibling : target;

            if (reference !== draggedCard) {
                container.insertBefore(draggedCard, reference);
            }
        });

        container.addEventListener('dragend', function (event) {
            const card = event.target.closest('[data-card-id]');
            if (!card || card !== draggedCard) return;

            card.classList.remove('dragging');
            const currentLayout = getLayout();
            if (JSON.stringify(currentLayout) !== JSON.stringify(layoutBeforeDrag)) {
                saveLayout(currentLayout, layoutBeforeDrag);
            }
            draggedCard = null;
            layoutBeforeDrag = null;
        });
    });
})();
