<dialog
    class="calendar-dialog"
    data-calendar-dialog
    data-reservations-endpoint="<?= htmlspecialchars($calendarReservationsEndpoint, ENT_QUOTES, 'UTF-8') ?>"
    aria-labelledby="calendar-dialog-title"
>
    <div class="calendar-dialog-heading">
        <h2 id="calendar-dialog-title">Calendário de reservas</h2>
    </div>
    <div class="calendar-exposure-layout">
        <?php require __DIR__ . '/calendar.php'; ?>

        <section class="availability-panel is-open is-collapsed" aria-labelledby="calendar-reservations-title" aria-hidden="true">
            <header class="availability-header">
                <div>
                    <h2 id="calendar-reservations-title">Reservas de <span data-reservations-room></span></h2>
                    <p><strong>Data selecionada:</strong> <span data-reservations-date></span></p>
                </div>
            </header>
            <p class="availability-message" data-reservations-message role="status" aria-live="polite">
                Selecione uma data para consultar as reservas.
            </p>
            <ol class="availability-list" data-reservation-list></ol>
        </section>
    </div>
</dialog>
