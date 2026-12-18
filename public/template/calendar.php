<?php 
//sim, fiz uma tag php so pra comentar msm

//TODO: adicionar fontawesome quando aplicada no front

/*label dayPicker tem um incone de selecao de dia do font wosome <i>*/
?>

<?php
/** @var Slot[] $slots */
?>

<div class="calendar" data-calendar>
    <header class="calendar-toolbar">
        <div class="calendar-filters">
            <div class="form-group">
                <label for="calendar-date">DATA</label>
                <input
                    type="date"
                    id="calendar-date"
                    name="calendar_date"
                    data-calendar-date
                >
            </div>

            <div class="form-group">
                <label for="calendar-slot">SALA</label>
                <select id="calendar-slot" name="calendar_slot" data-calendar-slot required>
                    <option value="all" selected>Todas as salas</option>
                    <?php foreach ($slots as $slot): ?>
                        <option value="<?= htmlspecialchars((string) $slot->getId(), ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($slot->getName(), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="calendar-period">TURNO</label>
                <select id="calendar-period" name="calendar_period" data-calendar-period>
                    <option value="todos">Todos os turnos</option>
                    <option value="manha">Manhã</option>
                    <option value="tarde">Tarde</option>
                    <option value="noite">Noite</option>
                </select>
            </div>
        </div>

        <button
            type="button"
            class="close-button"
            data-calendar-close
            aria-label="Fechar calendário"
        >×</button>
    </header>

    <section class="calendar-month" aria-label="Seleção de dia">
        <div class="calendar-month-navigation">
            <button
                type="button"
                class="close-button calendar-month-button"
                data-calendar-previous
                aria-label="Mês anterior"
            >&lt;</button>
            <h2 data-calendar-month aria-live="polite"></h2>
            <button
                type="button"
                class="close-button calendar-month-button"
                data-calendar-next
                aria-label="Próximo mês"
            >&gt;</button>
        </div>

        <div class="calendar-weekdays" aria-hidden="true">
            <span>Dom</span>
            <span>Seg</span>
            <span>Ter</span>
            <span>Qua</span>
            <span>Qui</span>
            <span>Sex</span>
            <span>Sáb</span>
        </div>

        <div class="calendar-grid" data-calendar-grid></div>
    </section>

    <div class="calendar-legend" aria-label="Legenda">
        <span><i class="calendar-day-indicator is-today" aria-hidden="true"></i> Dia atual</span>
        <span><i class="calendar-day-indicator is-selected" aria-hidden="true"></i> Selecionado</span>
    </div>
</div>

<script>
(() => {
    const formatDateValue = (date) => {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");
        return `${year}-${month}-${day}`;
    };

    const parseDateValue = (value) => {
        const [year, month, day] = value.split("-").map(Number);
        return new Date(year, month - 1, day);
    };

    document.querySelectorAll("[data-calendar]").forEach((calendar) => {
        if (calendar.dataset.calendarInitialized === "true") {
            return;
        }

        calendar.dataset.calendarInitialized = "true";

        const dateInput = calendar.querySelector("[data-calendar-date]");
        const slotSelect = calendar.querySelector("[data-calendar-slot]");
        const periodSelect = calendar.querySelector("[data-calendar-period]");
        const monthLabel = calendar.querySelector("[data-calendar-month]");
        const daysGrid = calendar.querySelector("[data-calendar-grid]");
        const todayValue = formatDateValue(new Date());

        let selectedDate = dateInput.value;
        let visibleMonth = parseDateValue(selectedDate || todayValue);

        const emitSelectionChange = () => {
            if (!selectedDate) {
                return;
            }

            calendar.dataset.selectedDate = selectedDate;
            calendar.dispatchEvent(new CustomEvent("calendar:selection-change", {
                bubbles: true,
                detail: {
                    date: selectedDate,
                    slotId: slotSelect.value,
                    period: periodSelect.value,
                },
            }));
        };

        const renderMonth = () => {
            const year = visibleMonth.getFullYear();
            const month = visibleMonth.getMonth();
            const firstWeekday = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            monthLabel.textContent = new Intl.DateTimeFormat("pt-BR", {
                month: "long",
                year: "numeric",
            }).format(visibleMonth);

            daysGrid.replaceChildren();

            for (let index = 0; index < firstWeekday; index++) {
                const emptyDay = document.createElement("span");
                emptyDay.className = "calendar-day-empty";
                emptyDay.setAttribute("aria-hidden", "true");
                daysGrid.append(emptyDay);
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const date = new Date(year, month, day);
                const dateValue = formatDateValue(date);
                const dayButton = document.createElement("button");

                dayButton.type = "button";
                dayButton.className = "calendar-day";
                dayButton.textContent = String(day);
                dayButton.dataset.date = dateValue;
                dayButton.setAttribute("aria-pressed", String(dateValue === selectedDate));
                dayButton.setAttribute(
                    "aria-label",
                    new Intl.DateTimeFormat("pt-BR", { dateStyle: "full" }).format(date)
                );

                if (dateValue === todayValue) {
                    dayButton.classList.add("is-today");
                    dayButton.setAttribute("aria-current", "date");
                }

                if (dateValue === selectedDate) {
                    dayButton.classList.add("is-selected");
                }

                dayButton.addEventListener("click", () => {
                    selectedDate = dateValue;
                    dateInput.value = dateValue;
                    visibleMonth = new Date(year, month, 1);
                    renderMonth();
                    emitSelectionChange();
                });

                daysGrid.append(dayButton);
            }
        };

        calendar.querySelector("[data-calendar-previous]").addEventListener("click", () => {
            visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
            renderMonth();
        });

        calendar.querySelector("[data-calendar-next]").addEventListener("click", () => {
            visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
            renderMonth();
        });

        dateInput.addEventListener("change", () => {
            if (!dateInput.value) {
                selectedDate = "";
                calendar.dataset.selectedDate = "";
                visibleMonth = parseDateValue(todayValue);
                renderMonth();
                calendar.dispatchEvent(new CustomEvent("calendar:selection-clear", { bubbles: true }));
                return;
            }

            selectedDate = dateInput.value;
            visibleMonth = parseDateValue(selectedDate);
            renderMonth();
            emitSelectionChange();
        });

        slotSelect.addEventListener("change", emitSelectionChange);
        periodSelect.addEventListener("change", emitSelectionChange);

        calendar.querySelector("[data-calendar-close]").addEventListener("click", () => {
            calendar.hidden = true;
            calendar.dispatchEvent(new CustomEvent("calendar:close", { bubbles: true }));
        });

        renderMonth();
        calendar.dataset.selectedDate = selectedDate;
    });
})();
</script>
