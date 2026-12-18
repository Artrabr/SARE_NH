<?php
    require_once __DIR__ . '/../../bootstrap.php';
    require_once CLASS_PATH . 'User/User.php';
    require_once CLASS_PATH . 'Teacher/Teacher.php';
    require_once CLASS_PATH . 'Auth/Auth.php';
    require_once SLOT_PATH . 'SlotDB.php';
    require_once DATA_PATH . 'Connection.php';

    Auth::requireCategory('coordenador');

    $name = $_SESSION['obj_user']->getName();
    $slots = (new SlotDB(Connection::Connect()))->getAllSlots();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/x-icon" href="../midia/img/icone-reservas-ifsul-nh.svg"><!--LOGO DO SITE-->
    <title>Administração</title>
    <link rel="stylesheet" href="../public_css/calendar_style.css">
    <link rel="stylesheet" href="index.css">
    <script src="../template/calendar-modal.js" defer></script>
</head>
<body>
    <header class="topbar">
        <div class="brand">SARENH</div>
        <div class="topbar-user">
            <span>Bem-vindo, <?= htmlspecialchars($name) ?>!</span>
        </div>
    </header>

    <div class="admin-shell">
        <aside class="sidebar" aria-label="Sidebar de navegação">
            <div class="sidebar-title">Menu</div>
            <nav>
                <ul class="sidebar-nav">
                    <li><a href="index.php" class="active">Painel</a></li>
                    <li><a href="timelists/index.php">Reservas</a></li>
                    <li><a href="SlotsList/index.php">Salas</a></li>
                    <li><a href="clientList/index.php">Usuários</a></li>
                </ul>
            </nav>

            <div class="sidebar-footer">
                <a class="sidebar-logout-link" href="../pcs_EndSession.php">Deslogar</a>
                <a class="sidebar-back-link" href="../index.php">Voltar ao mapa</a>
            </div>
        </aside>

        <main class="content">
            <section class="panel">
                <h1>Painel administrativo</h1>
                <p>Gerencie reservas, usuários e salas do sistema.</p>
            </section>

            <section class="quick-actions">
                <a href="timelists/index.php">Gerenciar horários</a>
                <a href="SlotsList/index.php">Gerenciar registros de salas</a>
                <a href="clientList/index.php">Gerenciar usuários e professores</a>
                <button type="button" data-open-calendar>Calendário de reservas</button>
            </section>
        </main>
    </div>

    <dialog
        class="calendar-dialog"
        data-calendar-dialog
        data-reservations-endpoint="../pcs_PublicCalendarReservations.php"
        aria-labelledby="calendar-dialog-title"
    >
        <div class="calendar-dialog-heading">
            <h2 id="calendar-dialog-title">Calendário de reservas</h2>
        </div>
        <div class="calendar-exposure-layout">
            <?php require __DIR__ . '/../template/calendar.php'; ?>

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
</body>
</html>