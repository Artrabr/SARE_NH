<?php

// API GET restrita a coordenadores: retorna reservas do dia, de todas as salas ou da sala escolhida.
// Cada item inclui horário, sala, tópico, justificativa e status para a lista lateral do calendário.
require_once __DIR__ . '/../../bootstrap.php';
require_once CLASS_PATH . 'Reservation/ReservationDB.php';
require_once SLOT_PATH . 'SlotDB.php';
require_once DATA_PATH . 'Connection.php';

header('Content-Type: application/json; charset=utf-8');

function respondWithCalendarReservationsJson(array $payload, int $statusCode): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respondWithCalendarReservationsJson(['error' => 'Método não permitido'], 405);
}

$user = $_SESSION['obj_user'] ?? null;
if (!is_object($user) || !method_exists($user, 'getCategory') || $user->getCategory() !== 'coordenador') {
    respondWithCalendarReservationsJson(['error' => 'Acesso não autorizado'], 403);
}

$reservationDate = filter_input(INPUT_GET, 'date', FILTER_UNSAFE_RAW);
$slotId = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);

if (
    !is_string($reservationDate) ||
    !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
    !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
) {
    respondWithCalendarReservationsJson(['error' => 'Data inválida'], 400);
}

if ($slotId === false || ($slotId !== null && $slotId < 1)) {
    respondWithCalendarReservationsJson(['error' => 'Identificador de sala inválido'], 400);
}

try {
    $pdo = Connection::Connect();
    $reservationDB = new ReservationDB($pdo);
    $slotDB = new SlotDB($pdo);
    $slots = $slotDB->getAllSlots();
    $slotsById = [];
    $reservations = [];
    foreach ($slots as $slot) {
        $currentSlotId = $slot->getId();
        $slotsById[$currentSlotId] = $slot->getName();

        if ($slotId === null || $slotId === $currentSlotId) {
            // Reusa a consulta existente por sala; sem filtro, agrega o resultado de cada sala.
            foreach ($reservationDB->getReservationsBySlotAndDate($currentSlotId, $reservationDate) as $reservation) {
                $reservations[] = $reservation;
            }
        }
    }
} catch (PDOException $error) {
    error_log($error->getMessage());
    respondWithCalendarReservationsJson(['error' => 'Não foi possível consultar as reservas'], 500);
}

usort($reservations, static function ($left, $right): int {
    $timeOrder = strcmp($left->getStartTime(), $right->getStartTime());

    return $timeOrder !== 0 ? $timeOrder : $left->getSlot() <=> $right->getSlot();
});

$items = [];
foreach ($reservations as $reservation) {
    $items[] = [
        'slotId' => $reservation->getSlot(),
        'roomName' => $slotsById[$reservation->getSlot()] ?? 'Sala não encontrada',
        'startTime' => substr($reservation->getStartTime(), 0, 5),
        'endTime' => substr($reservation->getEndTime(), 0, 5),
        'topic' => $reservation->getTopic(),
        'reason' => $reservation->getReason(),
        'status' => $reservation->getStatus(),
    ];
}

respondWithCalendarReservationsJson(['reservations' => $items], 200);
