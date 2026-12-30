(function () {
    const dashboard = document.querySelector('.app-shell');
    const editDashboardButton = document.getElementById('editDashboardButton');
    const cardContainers = Array.from(document.querySelectorAll('#cardsGrid, #bottomGrid'));

    if (!dashboard || !editDashboardButton) return;

    let draggedCard = null;
    let layoutBeforeDrag = null;
    let savePending = false;

    function parseAgendaDate(value, allDay) {
        if (allDay && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
            const parts = value.split('-').map(Number);
            return new Date(parts[0], parts[1] - 1, parts[2]);
        }
        return new Date(value);
    }

    function formatAgendaDate(event, now) {
        const start = parseAgendaDate(event.start, event.allDay);
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const eventDay = new Date(start.getFullYear(), start.getMonth(), start.getDate());
        const dayDifference = Math.round((eventDay - today) / 86400000);
        const end = event.end ? parseAgendaDate(event.end, event.allDay) : null;

        if (start < now && end && end > now) {
            return 'Em andamento';
        }

        let dayLabel;
        if (dayDifference === 0) {
            dayLabel = 'Hoje';
        } else if (dayDifference === 1) {
            dayLabel = 'Amanhã';
        } else {
            dayLabel = new Intl.DateTimeFormat('pt-BR', {
                weekday: 'short',
                day: '2-digit',
                month: '2-digit'
            }).format(start);
        }

        const timeLabel = event.allDay
            ? 'Dia inteiro'
            : new Intl.DateTimeFormat('pt-BR', {
                hour: '2-digit',
                minute: '2-digit'
            }).format(start);

        return dayLabel + ' · ' + timeLabel;
    }

    function renderAgendaEvents(content, events) {
        content.replaceChildren();
        if (events.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'dashboard-agenda-message';
            emptyMessage.textContent = 'Você não tem compromissos nos próximos 7 dias.';
            content.appendChild(emptyMessage);
            return;
        }

        const list = document.createElement('ul');
        list.className = 'dashboard-agenda-list';
        const now = new Date();
        const eventTypes = {
            event: 'Evento',
            task: 'Tarefa',
            appointment: 'Agendamento'
        };

        events.slice(0, 3).forEach(function (event) {
            const item = document.createElement('li');
            item.className = 'dashboard-agenda-event';

            const marker = document.createElement('span');
            marker.className = 'dashboard-agenda-marker';
            marker.setAttribute('aria-hidden', 'true');
            const eventColor = event.backgroundColor || '';
            if (/^#[0-9a-f]{6}$/i.test(eventColor)) {
                marker.style.backgroundColor = eventColor;
            }

            const details = document.createElement('div');
            details.className = 'dashboard-agenda-event-details';

            const title = document.createElement('span');
            title.className = 'dashboard-agenda-event-title';
            title.textContent = event.title;

            const meta = document.createElement('span');
            meta.className = 'dashboard-agenda-event-meta';
            const properties = event.extendedProps || {};
            const typeLabel = eventTypes[properties.eventType] || 'Compromisso';
            const categoryLabel = typeof properties.category === 'string' && properties.category
                ? ' · ' + properties.category
                : '';
            meta.textContent = formatAgendaDate(event, now) + ' · ' + typeLabel + categoryLabel;

            details.append(title, meta);
            item.append(marker, details);
            list.appendChild(item);
        });

        content.appendChild(list);
    }

    function loadDashboardAgenda() {
        const agendaCard = document.querySelector('[data-dashboard-calendar]');
        const content = agendaCard && agendaCard.querySelector('[data-calendar-content]');
        if (!agendaCard || !content) return;

        const start = new Date();
        const end = new Date(start);
        end.setDate(end.getDate() + 7);

        const eventsUrl = new URL(agendaCard.dataset.eventsUrl, window.location.href);
        eventsUrl.search = new URLSearchParams({
            action: 'events',
            start: start.toISOString(),
            end: end.toISOString(),
            show_declined: '0',
            show_completed_tasks: '0'
        }).toString();

        fetch(eventsUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('A resposta do calendário foi ' + response.status + '.');
            }
            return response.json();
        }).then(function (events) {
            if (!Array.isArray(events)) {
                throw new Error('A resposta do calendário não contém uma lista de eventos.');
            }
            const validEvents = events.filter(function (event) {
                return event && typeof event.title === 'string' &&
                    typeof event.start === 'string' &&
                    !Number.isNaN(parseAgendaDate(event.start, event.allDay).getTime());
            }).sort(function (first, second) {
                return parseAgendaDate(first.start, first.allDay) -
                    parseAgendaDate(second.start, second.allDay);
            });
            renderAgendaEvents(content, validEvents);
        }).catch(function (error) {
            console.error('Não foi possível carregar a agenda do dashboard.', error);
            const message = document.createElement('p');
            message.className = 'dashboard-agenda-message dashboard-agenda-error';
            message.setAttribute('role', 'alert');
            message.textContent = 'Não foi possível carregar seus compromissos. Abra o calendário para tentar novamente.';
            content.replaceChildren(message);
        }).then(function () {
            agendaCard.classList.remove('skeleton');
            agendaCard.setAttribute('aria-busy', 'false');
            agendaCard.removeAttribute('data-skeleton-async');
        });
    }

    loadDashboardAgenda();

    function initializeDashboardStats() {
        const chartCard = document.querySelector('[data-dashboard-stats]');
        if (!chartCard) return;

        const metricSelect = chartCard.querySelector('[data-chart-metric]');
        const periodButtons = Array.from(chartCard.querySelectorAll('[data-chart-period]'));
        const typeButtons = Array.from(chartCard.querySelectorAll('[data-chart-type]'));
        const summary = chartCard.querySelector('[data-chart-summary]');
        const rangeLabel = chartCard.querySelector('[data-chart-range-label]');
        const chart = chartCard.querySelector('[data-chart-svg]');
        const legend = chartCard.querySelector('[data-chart-legend]');
        const emptyMessage = chartCard.querySelector('[data-chart-empty]');
        if (!metricSelect || !periodButtons.length || !typeButtons.length || !summary || !rangeLabel || !chart || !legend || !emptyMessage) {
            console.error('O gráfico do dashboard está incompleto.');
            return;
        }

        let chartData;
        try {
            chartData = JSON.parse(chartCard.dataset.chartData);
        } catch (error) {
            console.error('Não foi possível ler os dados do gráfico do dashboard.', error);
            emptyMessage.hidden = false;
            emptyMessage.textContent = 'Não foi possível carregar os dados do gráfico.';
            return;
        }

        const metricLabels = {
            concluidas: 'Tarefas concluídas',
            pontos: 'Pontos ganhos e gastos'
        };
        const categorySlices = [
            { key: 'diaria', label: 'Diárias', color: '#5688ff' },
            { key: 'semanal', label: 'Semanais', color: '#aa83ff' },
            { key: 'mensal', label: 'Mensais', color: '#f5aa53' },
            { key: 'meta', label: 'Metas', color: '#42c7a5' }
        ];
        const numberFormat = new Intl.NumberFormat('pt-BR');
        const svgNamespace = 'http://www.w3.org/2000/svg';

        function dateKey(date) {
            return date.getFullYear() + '-' +
                String(date.getMonth() + 1).padStart(2, '0') + '-' +
                String(date.getDate()).padStart(2, '0');
        }

        function createSeries(metric, period) {
            const today = new Date();
            let start;
            let count;
            if (period === 'mes') {
                start = new Date(today.getFullYear(), today.getMonth(), 1);
                count = new Date(today.getFullYear(), today.getMonth() + 1, 0).getDate();
            } else {
                const daysSinceMonday = (today.getDay() + 6) % 7;
                start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - daysSinceMonday);
                count = 7;
            }

            const dates = [];
            const labels = [];
            for (let index = 0; index < count; index++) {
                const date = new Date(start);
                date.setDate(start.getDate() + index);
                dates.push(date);

                if (period === 'semana') {
                    labels.push(new Intl.DateTimeFormat('pt-BR', { weekday: 'short' }).format(date).replace('.', '').slice(0, 3));
                } else {
                    const day = date.getDate();
                    labels.push(day === 1 || day % 5 === 0 ? String(day) : '');
                }
            }

            const series = metric === 'concluidas'
                ? [{
                    key: 'concluidas',
                    label: 'Tarefas concluídas',
                    color: '#5688ff',
                    values: dates.map(function (date) {
                        return Number(chartData.concluidas[dateKey(date)] || 0);
                    })
                }]
                : [
                    {
                        key: 'ganhos',
                        label: 'Pontos ganhos',
                        color: '#22a06b',
                        values: dates.map(function (date) {
                            return Number(chartData.ganhos[dateKey(date)] || 0);
                        })
                    },
                    {
                        key: 'gastos',
                        label: 'Pontos gastos',
                        color: '#d64545',
                        values: dates.map(function (date) {
                            return Number(chartData.gastos[dateKey(date)] || 0);
                        })
                    }
                ];

            return { series: series, labels: labels, dates: dates, start: start };
        }

        function appendSvgElement(name, attributes, textContent) {
            const element = document.createElementNS(svgNamespace, name);
            Object.keys(attributes).forEach(function (attribute) {
                element.setAttribute(attribute, attributes[attribute]);
            });
            if (textContent !== undefined) element.textContent = textContent;
            chart.appendChild(element);
            return element;
        }

        function sumValues(values) {
            return values.reduce(function (sum, value) {
                return sum + value;
            }, 0);
        }

        function createPieSlices(metric, series) {
            if (metric === 'pontos') {
                return series.series.map(function (item) {
                    return {
                        label: item.label,
                        value: sumValues(item.values),
                        color: item.color
                    };
                });
            }

            return categorySlices.map(function (category) {
                const categoryByDate = chartData.tipos[category.key] || {};
                const value = series.dates.reduce(function (sum, date) {
                    return sum + Number(categoryByDate[dateKey(date)] || 0);
                }, 0);
                return { label: category.label, value: value, color: category.color };
            });
        }

        function appendSummaryItem(value, label) {
            const item = document.createElement('div');
            item.className = 'status-chart-summary-item';
            const number = document.createElement('strong');
            number.textContent = numberFormat.format(value);
            const description = document.createElement('span');
            description.textContent = label;
            item.append(number, description);
            summary.appendChild(item);
        }

        function renderLegend(items) {
            legend.replaceChildren();
            if (!items.some(function (item) { return item.value > 0; })) return;

            items.forEach(function (item) {
                const entry = document.createElement('div');
                entry.className = 'status-chart-legend-item';
                const marker = document.createElement('span');
                marker.className = 'status-chart-legend-marker';
                marker.style.backgroundColor = item.color;
                marker.setAttribute('aria-hidden', 'true');
                const label = document.createElement('span');
                label.className = 'status-chart-legend-label';
                label.textContent = item.label;
                const value = document.createElement('strong');
                value.textContent = numberFormat.format(item.value);
                entry.append(marker, label, value);
                legend.appendChild(entry);
            });
        }

        function renderColumnChart(series, metric) {
            chart.replaceChildren();
            const width = Math.max(220, Math.round(chart.clientWidth || chart.parentElement.clientWidth || 640));
            const height = 220;
            chart.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
            chart.setAttribute('aria-label', metricLabels[metric] + ' por dia');
            const title = document.createElementNS(svgNamespace, 'title');
            title.textContent = metricLabels[metric] + ' por dia';
            chart.appendChild(title);

            const padding = { top: 14, right: 8, bottom: 32, left: 38 };
            const plotWidth = width - padding.left - padding.right;
            const plotHeight = height - padding.top - padding.bottom;
            const allValues = series.series.reduce(function (values, item) {
                return values.concat(item.values);
            }, []);
            const dataMaximum = Math.max(0, ...allValues);
            const axisMaximum = dataMaximum <= 3
                ? Math.max(1, dataMaximum)
                : Math.ceil(dataMaximum / 4) * 4;
            const tickCount = Math.min(4, axisMaximum);
            const slotWidth = plotWidth / series.dates.length;
            const groupWidth = slotWidth * 0.8;
            const barGap = series.series.length > 1 ? Math.min(2, groupWidth / 5) : 0;
            const barWidth = Math.max(
                1,
                Math.min(28, (groupWidth - barGap * (series.series.length - 1)) / series.series.length)
            );

            for (let tick = 0; tick <= tickCount; tick++) {
                const value = axisMaximum * tick / tickCount;
                const y = padding.top + plotHeight - plotHeight * tick / tickCount;
                appendSvgElement('line', {
                    x1: padding.left,
                    x2: width - padding.right,
                    y1: y,
                    y2: y,
                    class: 'status-chart-grid-line'
                });
                appendSvgElement('text', {
                    x: padding.left - 8,
                    y: y + 4,
                    'text-anchor': 'end',
                    class: 'status-chart-axis-label'
                }, numberFormat.format(Math.round(value)));
            }

            series.dates.forEach(function (date, index) {
                series.series.forEach(function (item, seriesIndex) {
                    const value = item.values[index];
                    const barHeight = value === 0 ? 0 : Math.max(2, plotHeight * value / axisMaximum);
                    const barGroupStart = padding.left + index * slotWidth + (slotWidth - groupWidth) / 2;
                    const x = barGroupStart + seriesIndex * (barWidth + barGap);
                    const y = padding.top + plotHeight - barHeight;
                    const bar = appendSvgElement('rect', {
                        x: x,
                        y: y,
                        width: barWidth,
                        height: barHeight,
                        rx: Math.min(4, barWidth / 2),
                        fill: item.color,
                        class: 'status-chart-bar'
                    });
                    const barTitle = document.createElementNS(svgNamespace, 'title');
                    barTitle.textContent = item.label + ' · ' + new Intl.DateTimeFormat('pt-BR', {
                        day: '2-digit',
                        month: '2-digit'
                    }).format(date) + ': ' + numberFormat.format(value);
                    bar.appendChild(barTitle);
                });

                if (series.labels[index]) {
                    appendSvgElement('text', {
                        x: padding.left + index * slotWidth + slotWidth / 2,
                        y: height - 9,
                        'text-anchor': 'middle',
                        class: 'status-chart-axis-label'
                    }, series.labels[index]);
                }
            });

            renderLegend(series.series.map(function (item) {
                return { label: item.label, value: sumValues(item.values), color: item.color };
            }));
        }

        function renderPieChart(slices, metric) {
            chart.replaceChildren();
            const width = Math.max(220, Math.round(chart.clientWidth || chart.parentElement.clientWidth || 640));
            const height = 220;
            chart.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
            chart.setAttribute('aria-label', metric === 'pontos'
                ? 'Comparação entre pontos ganhos e gastos'
                : 'Tarefas concluídas por frequência');
            const title = document.createElementNS(svgNamespace, 'title');
            title.textContent = chart.getAttribute('aria-label');
            chart.appendChild(title);

            const total = sumValues(slices.map(function (slice) { return slice.value; }));
            if (total > 0) {
                const centerX = width / 2;
                const centerY = height / 2;
                const radius = Math.min(width * 0.36, height * 0.42);
                const nonEmptySlices = slices.filter(function (slice) { return slice.value > 0; });

                if (nonEmptySlices.length === 1) {
                    appendSvgElement('circle', {
                        cx: centerX,
                        cy: centerY,
                        r: radius,
                        fill: nonEmptySlices[0].color,
                        class: 'status-chart-slice'
                    });
                } else {
                    let startAngle = -Math.PI / 2;
                    nonEmptySlices.forEach(function (slice) {
                        const endAngle = startAngle + (slice.value / total) * Math.PI * 2;
                        const startX = centerX + radius * Math.cos(startAngle);
                        const startY = centerY + radius * Math.sin(startAngle);
                        const endX = centerX + radius * Math.cos(endAngle);
                        const endY = centerY + radius * Math.sin(endAngle);
                        const largeArc = endAngle - startAngle > Math.PI ? 1 : 0;
                        const path = [
                            'M', centerX, centerY,
                            'L', startX, startY,
                            'A', radius, radius, 0, largeArc, 1, endX, endY,
                            'Z'
                        ].join(' ');
                        const slicePath = appendSvgElement('path', {
                            d: path,
                            fill: slice.color,
                            class: 'status-chart-slice'
                        });
                        const sliceTitle = document.createElementNS(svgNamespace, 'title');
                        sliceTitle.textContent = slice.label + ': ' + numberFormat.format(slice.value);
                        slicePath.appendChild(sliceTitle);
                        startAngle = endAngle;
                    });
                }
            }

            renderLegend(slices);
        }

        function renderChart() {
            const metric = metricSelect.value;
            const period = chartCard.dataset.chartPeriod === 'mes' ? 'mes' : 'semana';
            const periodPhrase = period === 'semana' ? 'nesta semana' : 'neste mês';
            const series = createSeries(metric, period);
            const totals = series.series.map(function (item) {
                return {
                    label: item.label,
                    value: sumValues(item.values),
                    color: item.color
                };
            });
            const chartType = chartCard.dataset.chartType === 'pizza' ? 'pizza' : 'coluna';
            const pieSlices = chartType === 'pizza' ? createPieSlices(metric, series) : totals;
            const totalValue = sumValues(pieSlices.map(function (slice) { return slice.value; }));

            summary.replaceChildren();
            if (metric === 'pontos') {
                totals.forEach(function (item) {
                    appendSummaryItem(item.value, item.label.toLowerCase() + ' ' + periodPhrase);
                });
            } else {
                appendSummaryItem(
                    totals[0].value,
                    (totals[0].value === 1 ? 'tarefa concluída ' : 'tarefas concluídas ') + periodPhrase
                );
            }

            rangeLabel.textContent = period === 'semana'
                ? 'Semana atual'
                : 'Este mês · ' + new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' }).format(series.start);
            emptyMessage.hidden = totalValue > 0;
            emptyMessage.textContent = totalValue > 0
                ? ''
                : 'Sem dados para este indicador no período selecionado.';

            if (chartType === 'pizza') {
                renderPieChart(pieSlices, metric);
            } else {
                renderColumnChart(series, metric);
            }
        }

        metricSelect.addEventListener('change', renderChart);
        periodButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                chartCard.dataset.chartPeriod = button.dataset.chartPeriod;
                periodButtons.forEach(function (periodButton) {
                    periodButton.setAttribute('aria-pressed', String(periodButton === button));
                });
                renderChart();
            });
        });
        typeButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                chartCard.dataset.chartType = button.dataset.chartType;
                typeButtons.forEach(function (typeButton) {
                    typeButton.setAttribute('aria-pressed', String(typeButton === button));
                });
                renderChart();
            });
        });

        renderChart();
        window.addEventListener('resize', renderChart);
    }

    initializeDashboardStats();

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
