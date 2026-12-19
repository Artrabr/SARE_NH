<?php

require_once __DIR__ . '/../bootstrap.php';
require_once CLASS_PATH . 'Auth/Auth.php';
require_once CLASS_PATH . 'Reservation/ReservationDB.php';
require_once DATA_PATH . 'Connection.php';

Auth::requireCategory('coordenador', PUBLIC_URL . '/');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método não permitido.');
}

$slotId = filter_var($_POST['slot_id'] ?? null, FILTER_VALIDATE_INT);
$redirectToIndex = static function (string $result, ?int $slotId): void {
    $query = [$result => 'true'];
    if ($slotId !== null) {
        $query['slot_id'] = (string) $slotId;
    }

    header('Location: ' . PUBLIC_URL . '/index.php?' . http_build_query($query));
    exit;
};

if ($slotId === false || $slotId < 1) {
    $redirectToIndex('reserva_institucional_invalida', null);
}

$topic = $_POST['topic'] ?? null;
$startTime = $_POST['start_time'] ?? null;
$endTime = $_POST['end_time'] ?? null;
$reservationDate = $_POST['reservation_date'] ?? null;
$reservationDateEnd = $_POST['reservation_date_end'] ?? null;
$reason = $_POST['reason'] ?? null;

if (
    !is_string($topic) ||
    trim($topic) === '' ||
    !is_string($startTime) ||
    !is_string($endTime) ||
    !is_string($reservationDate) ||
    !is_string($reservationDateEnd) ||
    !is_string($reason) ||
    trim($reason) === '' ||
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime) ||
    $endTime <= $startTime
) {
    $redirectToIndex('reserva_institucional_invalida', $slotId);
}

try {
    $reservationDB = new ReservationDB(Connection::Connect());
    $reservationDB->createReservationInThisRange(
        (int) $_SESSION['obj_user']->getId(),
        $slotId,
        trim($topic),
        $startTime,
        $endTime,
        $reservationDate,
        $reservationDateEnd,
        trim($reason)
    );
} catch (DomainException $error) {
    $redirectToIndex('reserva_institucional_ocupada', $slotId);
} catch (InvalidArgumentException $error) {
    $redirectToIndex('reserva_institucional_invalida', $slotId);
} catch (PDOException $error) {
    error_log($error->getMessage());
    $redirectToIndex('reserva_institucional_erro', $slotId);
}

$redirectToIndex('reserva_institucional_sucesso', $slotId);
