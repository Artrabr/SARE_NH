<?php
require_once __DIR__ . '/../bootstrap.php';
require_once CLASS_PATH . 'Auth/Auth.php';

Auth::requireCategory('coordenador', PUBLIC_URL . '/');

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

            <section class="reservations-panel" aria-labelledby="reservations-title">
                <h2 id="reservations-title">Reservas do dia</h2>
                <p data-reservations-date></p>
                <p class="reservation-message" data-reservations-message role="status" aria-live="polite">
                    Carregando reservas...
                </p>
                <ol class="reservation-list" data-reservation-list></ol>
            </section>
        </div>
    </main>

    <script>
        (() => {
            const calendar = document.querySelector("[data-calendar]");
            const list = document.querySelector("[data-reservation-list]");
            const message = document.querySelector("[data-reservations-message]");
            const dateLabel = document.querySelector("[data-reservations-date]");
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
                return new Intl.DateTimeFormat("pt-BR", {
                    dateStyle: "long",
                }).format(new Date(year, month - 1, day));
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
                    item.className = "reservation-item";

                    const time = document.createElement("div");
                    time.className = "reservation-time";
                    time.textContent = `${reservation.startTime}–${reservation.endTime}`;

                    const details = document.createElement("div");
                    const topic = document.createElement("h3");
                    topic.className = "reservation-topic";
                    topic.textContent = reservation.topic;

                    const room = document.createElement("p");
                    room.className = "reservation-room";
                    room.textContent = reservation.roomName;

                    const status = document.createElement("span");
                    status.className = "reservation-state";
                    status.textContent = reservation.status === "confirmed" ? "Confirmada" : "Pendente";

                    details.append(topic, room, status);
                    item.append(time, details);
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
