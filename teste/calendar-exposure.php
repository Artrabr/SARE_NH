<?php
require_once __DIR__ . '/../bootstrap.php';
require_once CLASS_PATH . 'Auth/Auth.php';
require_once SLOT_PATH . 'SlotDB.php';
require_once DATA_PATH . 'Connection.php';

$slots = (new SlotDB(Connection::Connect()))->getAllSlots();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exposição do calendário</title>
    <link rel="stylesheet" href="../public/public_css/index_style.css">
    <link rel="stylesheet" href="../public/public_css/calendar_style.css">
</head>
<body class="calendar-exposure-page">
    <main class="calendar-exposure-main">
        <header class="calendar-exposure-heading">
            <h1>Exposição de reservas no calendário</h1>
            <p>Todas as salas são exibidas por padrão. Use o filtro para restringir a uma sala.</p>
            <p>Turnos provisórios: manhã, 07:30–12:00; tarde, 12:00–18:00; noite, 18:00–22:00.</p>
        </header>

        <div class="calendar-exposure-layout">
            <?php require __DIR__ . '/../public/template/calendar.php'; ?>

            <section class="availability-panel is-open" aria-labelledby="reservations-title">
                <header class="availability-header">
                    <div>
                        <h2 id="reservations-title">Reservas de <span data-reservations-room></span></h2>
                        <p><strong>Data selecionada:</strong> <span data-reservations-date></span></p>
                    </div>
                </header>

                <p class="availability-message" data-reservations-message role="status" aria-live="polite">
                    Carregando reservas...
                </p>
                <ol class="availability-list" data-reservation-list></ol>
            </section>
        </div>
    </main>

    <script>
        (() => {
            const calendar = document.querySelector("[data-calendar]");
            const list = document.querySelector("[data-reservation-list]");
            const message = document.querySelector("[data-reservations-message]");
            const dateLabel = document.querySelector("[data-reservations-date]");
            const roomLabel = document.querySelector("[data-reservations-room]");
            const slotSelect = calendar.querySelector("[data-calendar-slot]");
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
                    icon.innerHTML = '<svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="7" r="4"></circle><path d="M4 21v-2a8 8 0 0 1 16 0v2z"></path></svg>';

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

                    const topic = document.createElement("p");
                    const topicLabel = document.createElement("strong");
                    topicLabel.textContent = "Matéria: ";
                    topic.append(topicLabel, document.createTextNode(reservation.topic));

                    const room = document.createElement("p");
                    const roomLabel = document.createElement("strong");
                    roomLabel.textContent = "Sala: ";
                    room.append(roomLabel, document.createTextNode(reservation.roomName));

                    const reason = document.createElement("p");
                    const reasonLabel = document.createElement("strong");
                    reasonLabel.textContent = "Justificativa: ";
                    reason.append(reasonLabel, document.createTextNode(reservation.reason || "Não informado"));

                    const status = document.createElement("p");
                    const statusLabel = document.createElement("strong");
                    statusLabel.textContent = "Situação: ";
                    status.append(statusLabel, document.createTextNode(
                        reservation.status === "confirmed" ? "Confirmada" : "Pendente"
                    ));

                    texts.append(topic, reason, room, status);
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

                    item.addEventListener("pointerenter", activateItem);
                    timeRow.addEventListener("focus", activateItem);
                    timeRow.addEventListener("click", activateItem);
                    fragment.append(item);
                });

                list.append(fragment);
                message.textContent = range === null
                    ? `${filteredReservations.length} reserva(s) neste dia.`
                    : `${filteredReservations.length} reserva(s) neste turno.`;
            };

            document.addEventListener("calendar:selection-change", async (event) => {
                const requestNumber = ++latestRequest;
                const { date, slotId, period } = event.detail;

                dateLabel.textContent = formatDate(date);
                roomLabel.textContent = slotSelect.value === "all"
                    ? "todas as salas"
                    : slotSelect.options[slotSelect.selectedIndex].textContent.trim();
                list.replaceChildren();

                message.textContent = "Carregando reservas...";

                const endpoint = new URL("../public/pcs_CalendarReservations.php", window.location.href);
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

                    renderReservations(result.reservations, periodRanges[period]);
                } catch (error) {
                    if (requestNumber === latestRequest) {
                        message.textContent = error.message;
                    }
                }
            });

            calendar.dispatchEvent(new CustomEvent("calendar:selection-change", {
                bubbles: true,
                detail: {
                    date: calendar.dataset.selectedDate,
                    slotId: slotSelect.value,
                    period: calendar.querySelector("[data-calendar-period]").value,
                },
            }));
        })();
    </script>
</body>
</html>
