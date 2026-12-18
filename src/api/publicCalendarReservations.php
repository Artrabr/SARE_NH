<?php

require_once __DIR__ . '/../../bootstrap.php';
require_once CLASS_PATH . 'Reservation/ReservationDB.php';
require_once SLOT_PATH . 'SlotDB.php';
require_once DATA_PATH . 'Connection.php';

header('Content-Type: application/json; charset=utf-8');

function respondWithPublicCalendarReservationsJson(array $payload, int $statusCode): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respondWithPublicCalendarReservationsJson(['error' => 'Método não permitido'], 405);
}

$reservationDate = filter_input(INPUT_GET, 'date', FILTER_UNSAFE_RAW);
$slotId = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);

if (
    !is_string($reservationDate) ||
    !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
    !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
) {
    respondWithPublicCalendarReservationsJson(['error' => 'Data inválida'], 400);
}

if ($slotId === false || ($slotId !== null && $slotId < 1)) {
    respondWithPublicCalendarReservationsJson(['error' => 'Identificador de sala inválido'], 400);
}

try {
    $pdo = Connection::Connect();
    $reservationDB = new ReservationDB($pdo);
    $slotDB = new SlotDB($pdo);
    $reservations = [];

    foreach ($slotDB->getAllSlots() as $slot) {
        $currentSlotId = $slot->getId();
        if ($slotId !== null && $slotId !== $currentSlotId) {
            continue;
        }

        foreach ($reservationDB->getReservationsBySlotAndDate($currentSlotId, $reservationDate) as $reservation) {
            $reservations[] = [
                'slotId' => $currentSlotId,
                'roomName' => $slot->getName(),
                'startTime' => substr($reservation->getStartTime(), 0, 5),
                'endTime' => substr($reservation->getEndTime(), 0, 5),
                'topic' => $reservation->getTopic(),
                'reason' => $reservation->getReason(),
                'status' => $reservation->getStatus(),
            ];
        }
    }
} catch (PDOException $error) {
    error_log($error->getMessage());
    respondWithPublicCalendarReservationsJson(['error' => 'Não foi possível consultar as reservas'], 500);
}

usort($reservations, static function (array $left, array $right): int {
    $timeOrder = strcmp($left['startTime'], $right['startTime']);

    return $timeOrder !== 0 ? $timeOrder : strcmp($left['roomName'], $right['roomName']);
});

respondWithPublicCalendarReservationsJson(['reservations' => $reservations], 200);
