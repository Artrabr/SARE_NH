<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once CLASS_PATH . 'Reservation/ReservationDB.php';
require_once DATA_PATH . 'Connection.php';

header('Content-Type: application/json; charset=utf-8');

function respondWithAvailabilityJson(array $payload, int $statusCode): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respondWithAvailabilityJson(['error' => 'Método não permitido'], 405);
}

$slotId = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);
$reservationDate = filter_input(INPUT_GET, 'date', FILTER_UNSAFE_RAW);

if ($slotId === null || $slotId === false || $slotId < 1) {
    respondWithAvailabilityJson(['error' => 'Identificador de sala inválido'], 400);
}

if (
    !is_string($reservationDate) ||
    !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
    !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
) {
    respondWithAvailabilityJson(['error' => 'Data inválida'], 400);
}

try {
    $reservationDb = new ReservationDB(Connection::Connect());
    $reservations = $reservationDb->getReservationsBySlotAndDate($slotId, $reservationDate);
} catch (PDOException $error) {
    error_log($error->getMessage());
    respondWithAvailabilityJson(['error' => 'Não foi possível consultar as disponibilidades'], 500);
}

$items = [];
foreach ($reservations as $reservation) {
    $items[] = [
        'startTime' => substr($reservation->getStartTime(), 0, 5),
        'endTime' => substr($reservation->getEndTime(), 0, 5),
        'topic' => $reservation->getTopic(),
        'reason' => $reservation->getReason(),
    ];
}

respondWithAvailabilityJson(['reservations' => $items], 200);
