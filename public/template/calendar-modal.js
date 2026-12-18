(() => {
    const dialog = document.querySelector("[data-calendar-dialog]");
    const calendar = dialog?.querySelector("[data-calendar]");

    if (!dialog || !calendar) {
        return;
    }

    const panel = dialog.querySelector(".availability-panel");
    const list = dialog.querySelector("[data-reservation-list]");
    const message = dialog.querySelector("[data-reservations-message]");
    const dateLabel = dialog.querySelector("[data-reservations-date]");
    const roomLabel = dialog.querySelector("[data-reservations-room]");
    const slotSelect = calendar.querySelector("[data-calendar-slot]");
    const periodSelect = calendar.querySelector("[data-calendar-period]");
    const periodRanges = {
        todos: null,
        manha: [450, 720],
        tarde: [720, 1080],
        noite: [1080, 1320],
    };
    let latestRequest = 0;

    const timeToMinutes = (time) => {
        const [hours, minutes] = time.split(":").map(Number);
        return hours * 60 + minutes;
    };

    const formatDate = (value) => {
        const [year, month, day] = value.split("-").map(Number);
        return new Intl.DateTimeFormat("pt-BR").format(new Date(year, month - 1, day));
    };

    const renderReservations = (reservations, range) => {
        list.replaceChildren();

        const filteredReservations = range === null
            ? reservations
            : reservations.filter((reservation) => (
                timeToMinutes(reservation.startTime) < range[1] &&
                timeToMinutes(reservation.endTime) > range[0]
            ));

        if (filteredReservations.length === 0) {
            message.textContent = range === null
                ? "Nenhuma reserva encontrada neste dia."
                : "Nenhuma reserva encontrada neste turno.";
            return;
        }

        const fragment = document.createDocumentFragment();
        filteredReservations.forEach((reservation) => {
            const item = document.createElement("li");
            item.className = "avail-item";

            const timeRow = document.createElement("button");
            timeRow.type = "button";
            timeRow.className = "avail-time-row";
            timeRow.setAttribute("aria-expanded", "false");

            const icon = document.createElement("span");
            icon.className = "avail-icon";
            icon.setAttribute("aria-hidden", "true");
            icon.textContent = "•";

            const startTime = document.createElement("span");
            startTime.className = "avail-start";
            startTime.textContent = reservation.startTime;

            const endTime = document.createElement("span");
            endTime.className = "avail-end";
            endTime.textContent = reservation.endTime;
            timeRow.append(icon, startTime, endTime);

            const details = document.createElement("div");
            details.className = "avail-details";
            const texts = document.createElement("div");
            texts.className = "avail-texts";

            const addDetail = (label, value) => {
                const paragraph = document.createElement("p");
                const strong = document.createElement("strong");
                strong.textContent = `${label}: `;
                paragraph.append(strong, document.createTextNode(value || ""));
                texts.append(paragraph);
            };

            addDetail("Sala", reservation.roomName);
            addDetail("Matéria", reservation.topic);
            addDetail("Justificativa", reservation.reason || "Não informado");
            addDetail("Situação", {
                confirmed: "Confirmada",
                pending: "Pendente",
                rejected: "Rejeitada",
                cancelled: "Cancelada",
            }[reservation.status] || "Indefinida");
            details.append(texts);
            item.append(timeRow, details);

            const activateItem = () => {
                list.querySelectorAll(".avail-item.is-active").forEach((activeItem) => {
                    if (activeItem !== item) {
                        activeItem.classList.remove("is-active");
                        activeItem.querySelector(".avail-time-row").setAttribute("aria-expanded", "false");
                    }
                });
                item.classList.add("is-active");
                timeRow.setAttribute("aria-expanded", "true");
            };

            timeRow.addEventListener("click", activateItem);
            timeRow.addEventListener("focus", () => {
                if (!item.classList.contains("is-active")) {
                    activateItem();
                }
            });
            fragment.append(item);
        });

        list.append(fragment);
        message.textContent = range === null
            ? `${filteredReservations.length} reserva(s) neste dia.`
            : `${filteredReservations.length} reserva(s) neste turno.`;
    };

    const clearSelection = () => {
        latestRequest++;
        panel.classList.add("is-collapsed");
        panel.setAttribute("aria-hidden", "true");
        list.replaceChildren();
        dateLabel.textContent = "";
        roomLabel.textContent = "";
        message.textContent = "Selecione uma data para consultar as reservas.";
    };

    const loadReservations = async (selection) => {
        if (!selection || !selection.date) {
            clearSelection();
            return;
        }

        const requestNumber = ++latestRequest;
        const { date, slotId, period } = selection;
        panel.classList.remove("is-collapsed");
        panel.setAttribute("aria-hidden", "false");
        dateLabel.textContent = formatDate(date);
        roomLabel.textContent = slotId === "all"
            ? "todas as salas"
            : slotSelect.options[slotSelect.selectedIndex].textContent.trim();
        list.replaceChildren();
        message.textContent = "Carregando reservas...";

        const endpoint = new URL(dialog.dataset.reservationsEndpoint, window.location.href);
        endpoint.searchParams.set("date", date);
        if (slotId !== "all") {
            endpoint.searchParams.set("slot_id", slotId);
        }

        try {
            const response = await fetch(endpoint, {
                headers: { Accept: "application/json" },
            });
            const result = await response.json();

            if (requestNumber !== latestRequest) {
                return;
            }
            if (!response.ok) {
                throw new Error(result.error || "Não foi possível carregar as reservas.");
            }
            if (!Array.isArray(result.reservations)) {
                throw new Error("A resposta de reservas está em formato inválido.");
            }

            renderReservations(result.reservations, periodRanges[period] ?? null);
        } catch (error) {
            if (requestNumber === latestRequest) {
                message.textContent = error instanceof Error
                    ? error.message
                    : "Não foi possível carregar as reservas.";
            }
        }
    };

    document.querySelectorAll("[data-open-calendar]").forEach((button) => {
        button.addEventListener("click", (event) => {
            event.preventDefault();
            calendar.hidden = false;
            dialog.showModal();
            if (calendar.dataset.selectedDate) {
                loadReservations({
                    date: calendar.dataset.selectedDate,
                    slotId: slotSelect.value,
                    period: periodSelect.value,
                });
            }
        });
    });

    calendar.addEventListener("calendar:selection-change", (event) => {
        loadReservations(event.detail);
    });
    calendar.addEventListener("calendar:selection-clear", clearSelection);
    calendar.addEventListener("calendar:close", () => dialog.close());
})();
