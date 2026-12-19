<?php

require_once __DIR__ . "/Reservation.php";
require_once __DIR__ . "/ReservationSearchResult.php";

class ReservationDB
{
    public const RECESS_INTERVALS = [
        [9 * 60 + 45, 10 * 60],
        [15 * 60 + 30, 15 * 60 + 45],
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function getReservationPeriods(): array
    {
        $periods = [];
        $start = 7 * 60 + 30;
        $limit = 22 * 60;
        $duration = 45;

        while ($start + $duration <= $limit) {
            $end = $start + $duration;
            $recessEnd = null;

            foreach (self::RECESS_INTERVALS as [$recessStart, $recessEndTime]) {
                if ($start < $recessEndTime && $end > $recessStart) {
                    $recessEnd = $recessEndTime;
                    break;
                }
            }

            if ($recessEnd !== null) {
                $start = $recessEnd;
                continue;
            }

            $periods[] = [
                'start_time' => self::formatMinutes($start),
                'end_time' => self::formatMinutes($end),
            ];
            $start = $end;
        }

        return $periods;
    }

    /* Retorna os intervalos de 45 minutos livres para uma sala na data informada*/
    public function availableTimes(string $date, int $slotId): array
    {
        if (
            $slotId < 1 ||
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dateParts) ||
            !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
        ) {
            throw new InvalidArgumentException('a data ou o id estao errados');
        }

        $stmt = $this->pdo->prepare(
            "SELECT reserved_slot_start_time, reserved_slot_end_time
             FROM `reservation`
             WHERE reserved_slot_date <= :range_end -- ta verificando se o bglh é maior mesmo pra n dar merda
             AND COALESCE(DATE(reserved_slot_date_end), reserved_slot_date) >= :range_start
             AND reserved_slot_slot_id = :slot_id
             AND reserved_slot_status IN ('pending', 'confirmed')"
        );
        $stmt->execute([
            'range_start' => $date, //ta pegando a range
            'range_end' => $date,
            'slot_id' => $slotId,
        ]);

        $results = [];
        $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach (self::getReservationPeriods() as $period) {
            $start = self::timeToMinutes($period['start_time']);
            $end = self::timeToMinutes($period['end_time']);
            $isAvailable = true;

            foreach ($reservations as $reservation) {
                [$reservedStartHour, $reservedStartMinute] = array_map(
                    'intval',
                    explode(':', substr($reservation['reserved_slot_start_time'], 0, 5))
                );
                [$reservedEndHour, $reservedEndMinute] = array_map(
                    'intval',
                    explode(':', substr($reservation['reserved_slot_end_time'], 0, 5))
                );
                $reservedStart = $reservedStartHour * 60 + $reservedStartMinute;
                $reservedEnd = $reservedEndHour * 60 + $reservedEndMinute;

                if ($start < $reservedEnd && $end > $reservedStart) {
                    $isAvailable = false;
                    break;
                }
            }

            if ($isAvailable) {
                $results[] = $period;
            }
        }

        return $results;
    }

    private static function timeToMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    private static function formatMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /*
     Busca reservas que comecam dentro do intervalo informado.
    
     Diferente dos metodos que retornam linhas associativas do PDO, este
     metodo transforma cada resultado em um ReservationSearchResult.
     Assim, os dados retornados nao dependem diretamente dos nomes das
     colunas usadas na consulta SQL.
    
     Exemplo de uso:
    
     $reservationDB = new ReservationDB(Connection::Connect());
     $reservations = $reservationDB->findOccupiedReservations('12:00', '15:00');
    
     foreach ($reservations as $reservation) {
         echo $reservation->getUserName();
         echo $reservation->getSlotName();
         echo $reservation->getTopic();
     }
    
     Os horarios devem estar no formato HH:MM. Se nao houver reservas,
     o retorno sera um array vazio.
    
     se divirta filhao :D
     
     @return ReservationSearchResult[]
     */
    public function findOccupiedReservations(string $timeStart, string $endTime): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                user.user_name,
                user.user_email,
                slot.slot_name,
                slot.slot_institutional_name,
                reservation.reserved_slot_topic,
                reservation.reserved_slot_start_time,
                reservation.reserved_slot_end_time
             FROM `user`
             INNER JOIN reservation
                ON user.user_id = reservation.reserved_slot_user_id
             INNER JOIN slot
                ON slot.slot_id = reservation.reserved_slot_slot_id
             WHERE reservation.reserved_slot_start_time BETWEEN ? AND ?
             ORDER BY reservation.reserved_slot_start_time'
        );
        $stmt->execute([$timeStart, $endTime]);

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $results[] = new ReservationSearchResult(
                $row['user_name'],
                $row['user_email'],
                $row['slot_name'],
                $row['slot_institutional_name'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time']
            );
        }

        return $results;
    }

    /*
        Busca as reservas de um usuario que comecam dentro do intervalo informado.
        
        Exemplo de uso:
        
        $reservationDB = new ReservationDB(Connection::Connect());
        $reservations = $reservationDB->findOccupiedReservationsByUserId(12, '12:00', '15:00');
        
        foreach ($reservations as $reservation) {
            echo $reservation->getUserName();
            echo $reservation->getSlotName();
            echo $reservation->getTopic();
        }
        
        O primeiro argumento e o ID do usuario. Os horarios devem estar no
        formato HH:MM. Se nao houver reservas, o retorno sera um array vazio.
        
        @return ReservationSearchResult[]
    */
    public function findOccupiedReservationsByUserId(int $userId,string $timeStart,string $endTime): array 
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('A valid user ID is required');
        }

        $stmt = $this->pdo->prepare(
            'SELECT
                user.user_name,
                user.user_email,
                slot.slot_name,
                slot.slot_institutional_name,
                reservation.reserved_slot_topic,
                reservation.reserved_slot_start_time,
                reservation.reserved_slot_end_time
             FROM `user`
             INNER JOIN reservation
                ON user.user_id = reservation.reserved_slot_user_id
             INNER JOIN slot
                ON slot.slot_id = reservation.reserved_slot_slot_id
             WHERE reservation.reserved_slot_start_time BETWEEN ? AND ?
             AND reservation.reserved_slot_user_id = ?
             ORDER BY reservation.reserved_slot_start_time'
        );
        $stmt->execute([$timeStart, $endTime, $userId]);

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $results[] = new ReservationSearchResult(
                $row['user_name'],
                $row['user_email'],
                $row['slot_name'],
                $row['slot_institutional_name'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time']
            );
        }

        return $results;
    }

    public function isReservationConflicting(
        int $slotId,
        string $reservationDate,
        string $startTime,
        string $endTime,
        ?string $reservationDateEnd = null // atualizacao com os horarios institucioansi
    ): bool
    {
        if (!$this->isAllowedStartTime($startTime) || $this->overlapsRecess($startTime, $endTime)) {
            return true;
        }

        $conflictingReservations = $this->getReservationInThisRange(
            $slotId,
            $reservationDate,
            $startTime,
            $endTime,
            $reservationDateEnd
        );
        return !empty($conflictingReservations);
    }

    private function isAllowedStartTime(string $startTime): bool
    {
        foreach (self::getReservationPeriods() as $period) {
            if ($period['start_time'] === $startTime) {
                return true;
            }
        }

        return false;
    }

    private function overlapsRecess(string $startTime, string $endTime): bool
    {
        $start = self::timeToMinutes($startTime);
        $end = self::timeToMinutes($endTime);

        foreach (self::RECESS_INTERVALS as [$recessStart, $recessEnd]) {
            if ($start < $recessEnd && $end > $recessStart) {
                return true;
            }
        }

        return false;
    }

    public function getReservationInThisRange(
        int $slotId,
        string $reservationDate,
        string $startTime,
        string $endTime,
        ?string $reservationDateEnd = null
    ): array
    {
        $reservationDateEnd = $reservationDateEnd ?? $reservationDate;
        $sql = "SELECT reserved_slot_id
            FROM `reservation`
            WHERE reserved_slot_slot_id = :slot_id
            AND reserved_slot_date <= :reservation_date_end
            AND COALESCE(DATE(reserved_slot_date_end), reserved_slot_date) >= :reservation_date_start
            AND reserved_slot_status IN ('pending', 'confirmed')
            AND reserved_slot_start_time < :end_time
            AND reserved_slot_end_time > :start_time";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'slot_id' => $slotId,
            'reservation_date_start' => $reservationDate,
            'reservation_date_end' => $reservationDateEnd,
            'start_time' => $startTime . ':00',
            'end_time' => $endTime . ':00',
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return Reservation[]
     */
    public function getReservationsBySlotAndDate(int $slotId, string $reservationDate): array
    {
        if ($slotId < 1) {
            throw new InvalidArgumentException('um id de sala é exigido');
        }

        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
            !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
        ) {
            throw new InvalidArgumentException('data invalida');
        }

        $stmt = $this->pdo->prepare(
            'SELECT reserved_slot_id, reserved_slot_user_id, reserved_slot_slot_id,
                    reserved_slot_topic, reserved_slot_start_time, reserved_slot_end_time,
                    reserved_slot_date, reserved_slot_date_end, reserved_slot_reason, reserved_slot_at,
                    reserved_slot_status
             FROM `reservation`
             WHERE reserved_slot_slot_id = :slot_id
               AND reserved_slot_date <= :reservation_date_end
               AND COALESCE(DATE(reserved_slot_date_end), reserved_slot_date) >= :reservation_date_start
               AND reserved_slot_status IN (\'pending\', \'confirmed\')
             ORDER BY reserved_slot_start_time'
        );
        $stmt->execute([
            'slot_id' => $slotId,
            'reservation_date_start' => $reservationDate,
            'reservation_date_end' => $reservationDate,
        ]);

        $reservations = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reservations[] = new Reservation(
                (int) $row['reserved_slot_id'],
                (int) $row['reserved_slot_user_id'],
                (int) $row['reserved_slot_slot_id'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time'],
                $row['reserved_slot_date'],
                $row['reserved_slot_reason'],
                $row['reserved_slot_at'],
                $row['reserved_slot_status'],
                $row['reserved_slot_date_end']
            );
        }

        return $reservations;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUpcomingReservationsBySlot(int $slotId): array
    {
        if ($slotId < 1) {
            throw new InvalidArgumentException('um id de sala é exigido');
        }

        $stmt = $this->pdo->prepare(
            'SELECT r.reserved_slot_user_id, u.user_name,
                    r.reserved_slot_topic, r.reserved_slot_start_time,
                    r.reserved_slot_end_time, r.reserved_slot_date,
                    DATE(r.reserved_slot_date_end) AS reserved_slot_date_end,
                    r.reserved_slot_reason
             FROM `reservation` AS r
             INNER JOIN `user` AS u
                ON u.user_id = r.reserved_slot_user_id
             WHERE r.reserved_slot_slot_id = :slot_id
               AND r.reserved_slot_status IN (\'pending\', \'confirmed\')
               AND (
                    (
                        r.reserved_slot_date_end IS NULL
                        AND (
                            r.reserved_slot_date > CURRENT_DATE
                            OR (
                                r.reserved_slot_date = CURRENT_DATE
                                AND r.reserved_slot_end_time > CURRENT_TIME
                            )
                        )
                    )
                    OR (
                        r.reserved_slot_date_end IS NOT NULL
                        AND DATE(r.reserved_slot_date_end) >= CURRENT_DATE
                        AND (
                            DATE(r.reserved_slot_date_end) > CURRENT_DATE
                            OR r.reserved_slot_end_time > CURRENT_TIME
                        )
                    )
               )
             ORDER BY r.reserved_slot_date, r.reserved_slot_start_time, r.reserved_slot_id
             LIMIT 3'
        );
        $stmt->execute(['slot_id' => $slotId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createReservation(
        int $userId,
        int $slotId,
        string $topic,
        string $startTime,
        string $endTime,
        string $reservationDate,
        ?string $reason
        ): Reservation 
    //cria uma reserva
    {
        if ($userId < 1 || $slotId < 1 || trim($topic) === '') {
            throw new InvalidArgumentException('A valid user, room, and non-empty topic are required');
        }

        if (
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime) ||
            $endTime <= $startTime
        ) {
            throw new InvalidArgumentException('A valid reservation time range is required');
        }

        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
            !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
        ) {
            throw new InvalidArgumentException('A valid reservation date is required');
        }

        if ($this->isReservationConflicting($slotId, $reservationDate, $startTime, $endTime)) {
            throw new DomainException('The selected time conflicts with an existing reservation');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO `reservation` (
                reserved_slot_user_id,
                reserved_slot_slot_id,
                reserved_slot_topic,
                reserved_slot_start_time,
                reserved_slot_end_time,
                reserved_slot_date,
                reserved_slot_reason
             ) VALUES (
                :user_id,
                :slot_id,
                :topic,
                :start_time,
                :end_time,
                :reservation_date,
                :reason
             )'
        );
        $stmt->execute([
            'user_id' => $userId,
            'slot_id' => $slotId,
            'topic' => trim($topic),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'reservation_date' => $reservationDate,
            'reason' => $reason,
        ]);

        $reservationId = (int) $this->pdo->lastInsertId();

        return new Reservation(
            $reservationId,
            $userId,
            $slotId,
            trim($topic),
            $startTime,
            $endTime,
            $reservationDate,
            $reason,
            date('Y-m-d H:i:s'),
            'pending'
        );
    }
    
    // metodo para pegar
    // reservas de um horario até outro de um (Y-m-d) até outro (Y-m-d) de uma sala 
    // especifica, e retornar um array de objetos Reservation
    public function createReservationInThisRange(
        int $userId,
        int $slotId,
        string $topic,
        string $startTime,
        string $endTime,
        string $reservationDate,
        string $reservationDateEnd,
        ?string $reason
        ): Reservation 
    //cria uma reserva
    {
        if ($userId < 1 || $slotId < 1 || trim($topic) === '') {
            throw new InvalidArgumentException('A valid user, room, and non-empty topic are required');
        }

        if ( //verifica se o horario ta pegando, fire, pega esse portugues de mogo kdkskdsksd, nao aguento mais isso cara ;-;
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime) ||
            $endTime <= $startTime
        ) {
            throw new InvalidArgumentException('A valid reservation time range is required'); // assumo, aqui eu deixei o gpt escrever pq eu escrevi valyd
        }

        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDate, $dateParts) ||
            !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
        ) {
            throw new InvalidArgumentException('A valid reservation date is required');
        }

        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $reservationDateEnd, $dateEndParts) ||
            !checkdate((int) $dateEndParts[2], (int) $dateEndParts[3], (int) $dateEndParts[1]) ||
            $reservationDateEnd < $reservationDate
        ) {
            throw new InvalidArgumentException('A valid reservation end date is required');
        }

        if ($this->isReservationConflicting(
            $slotId,
            $reservationDate,
            $startTime,
            $endTime,
            $reservationDateEnd
        )) {
            throw new DomainException('The selected time conflicts with an existing reservation');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO `reservation` (
                reserved_slot_user_id,
                reserved_slot_slot_id,
                reserved_slot_topic,
                reserved_slot_start_time,
                reserved_slot_end_time,
                reserved_slot_date,
                reserved_slot_date_end,
                reserved_slot_reason
             ) VALUES (
                :user_id,
                :slot_id,
                :topic,
                :start_time,
                :end_time,
                :reservation_date,
                :reservation_date_end,
                :reason
             )'
        );
        $stmt->execute([
            'user_id' => $userId,
            'slot_id' => $slotId,
            'topic' => trim($topic),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'reservation_date' => $reservationDate,
            'reservation_date_end' => $reservationDateEnd,
            'reason' => $reason,
        ]);

        $reservationId = (int) $this->pdo->lastInsertId();

        return new Reservation(
            $reservationId,
            $userId,
            $slotId,
            trim($topic),
            $startTime,
            $endTime,
            $reservationDate,
            $reason,
            date('Y-m-d H:i:s'),
            'pending',
            $reservationDateEnd
        );
    }

    public function updateReservationStatus(int $id, string $status): bool
    {
        $allowedStatuses = ['pending', 'confirmed', 'rejected', 'cancelled'];
        if ($id < 1 || !in_array($status, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Invalid reservation ID or status');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE `reservation`
             SET reserved_slot_status = ?
             WHERE reserved_slot_id = ?'
        );
        $stmt->execute([$status, $id]);

        return $stmt->rowCount() > 0;
    }

    public function getReservationById(int $id): ?Reservation
    //retorna a reserva por id
    {
        $stmt = $this->pdo->prepare(
            'SELECT reserved_slot.reserved_slot_id, reserved_slot.reserved_slot_user_id,
                    reserved_slot.reserved_slot_slot_id, reserved_slot.reserved_slot_topic,
                    reserved_slot.reserved_slot_start_time, reserved_slot.reserved_slot_end_time,
                    reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_date_end,
                    reserved_slot.reserved_slot_reason,
                    reserved_slot.reserved_slot_at, reserved_slot.reserved_slot_status
             FROM `reservation` AS reserved_slot
             WHERE reserved_slot.reserved_slot_id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return new Reservation(
            (int) $row['reserved_slot_id'],
            (int) $row['reserved_slot_user_id'],
            (int) $row['reserved_slot_slot_id'],
            $row['reserved_slot_topic'],
            $row['reserved_slot_start_time'],
            $row['reserved_slot_end_time'],
            $row['reserved_slot_date'],
            $row['reserved_slot_reason'],
            $row['reserved_slot_at'],
            $row['reserved_slot_status'],
            $row['reserved_slot_date_end']
        );
    }

    public function getUserReservationByUserId(int $userId): array
    //retorna todas as reservas de um usuario ou um array vazio
    {
        $stmt = $this->pdo->prepare(
            'SELECT reserved_slot.reserved_slot_id, reserved_slot.reserved_slot_user_id,
                    reserved_slot.reserved_slot_slot_id, reserved_slot.reserved_slot_topic,
                    reserved_slot.reserved_slot_start_time, reserved_slot.reserved_slot_end_time,
                    reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_date_end,
                    reserved_slot.reserved_slot_reason,
                    reserved_slot.reserved_slot_at, reserved_slot.reserved_slot_status
             FROM `reservation` AS reserved_slot
             WHERE reserved_slot.reserved_slot_user_id = ?
             ORDER BY reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_start_time'
        );

        $reservations = []; // vetor
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reservations[] = new Reservation(
                (int) $row['reserved_slot_id'],
                (int) $row['reserved_slot_user_id'],
                (int) $row['reserved_slot_slot_id'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time'],
                $row['reserved_slot_date'],
                $row['reserved_slot_reason'],
                $row['reserved_slot_at'],
                $row['reserved_slot_status'],
                $row['reserved_slot_date_end']
            );
        }

        return $reservations;
    }

    public function getUserReservationByUserIdAndStatus(int $userId, string $status): array
    //retorna todas as reservas de um usuario ou um array vazio
    {
        $stmt = $this->pdo->prepare(
            'SELECT reserved_slot.reserved_slot_id, reserved_slot.reserved_slot_user_id,
                    reserved_slot.reserved_slot_slot_id, reserved_slot.reserved_slot_topic,
                    reserved_slot.reserved_slot_start_time, reserved_slot.reserved_slot_end_time,
                    reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_date_end,
                    reserved_slot.reserved_slot_reason,
                    reserved_slot.reserved_slot_at, reserved_slot.reserved_slot_status
             FROM `reservation` AS reserved_slot
             WHERE reserved_slot.reserved_slot_user_id = ? 
             AND reserved_slot.reserved_slot_status = ?
             ORDER BY reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_start_time'
        );

        $reservations = []; // vetor
        $stmt->execute([$userId, $status]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reservations[] = new Reservation(
                (int) $row['reserved_slot_id'],
                (int) $row['reserved_slot_user_id'],
                (int) $row['reserved_slot_slot_id'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time'],
                $row['reserved_slot_date'],
                $row['reserved_slot_reason'],
                $row['reserved_slot_at'],
                $row['reserved_slot_status'],
                $row['reserved_slot_date_end']
            );
        }
        return $reservations;
    }

    public function getUserReservationByUserIdAndStatusAndPeriod(
        int $userId,
        string $status,
        ?string $startDate = null,
        ?string $endDate = null
    ): array
    {
        if ($userId < 1 || !in_array($status, ['pending', 'confirmed', 'rejected', 'cancelled'], true)) {
            throw new InvalidArgumentException('Invalid user ID or reservation status');
        }

        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            throw new InvalidArgumentException('The reservation date range is invalid');
        }

        $sql = 'SELECT reserved_slot.reserved_slot_id, reserved_slot.reserved_slot_user_id,
                       reserved_slot.reserved_slot_slot_id, reserved_slot.reserved_slot_topic,
                       reserved_slot.reserved_slot_start_time, reserved_slot.reserved_slot_end_time,
                       reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_date_end,
                       reserved_slot.reserved_slot_reason,
                       reserved_slot.reserved_slot_at, reserved_slot.reserved_slot_status
                FROM `reservation` AS reserved_slot
                WHERE reserved_slot.reserved_slot_user_id = ?
                AND reserved_slot.reserved_slot_status = ?';
        $parameters = [$userId, $status];

        if ($startDate !== null) {
            $sql .= ' AND COALESCE(DATE(reserved_slot.reserved_slot_date_end), reserved_slot.reserved_slot_date) >= ?';
            /*COALESCE é uma função SQL: retorna o primeiro valor que não seja NULL --> pega o higthtec*/
            $parameters[] = $startDate;
        }

        if ($endDate !== null) {
            $sql .= ' AND reserved_slot.reserved_slot_date <= ?';
            $parameters[] = $endDate;
        }

        $sql .= ' ORDER BY reserved_slot.reserved_slot_date, reserved_slot.reserved_slot_start_time';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parameters);

        $reservations = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reservations[] = new Reservation(
                (int) $row['reserved_slot_id'],
                (int) $row['reserved_slot_user_id'],
                (int) $row['reserved_slot_slot_id'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time'],
                $row['reserved_slot_date'],
                $row['reserved_slot_reason'],
                $row['reserved_slot_at'],
                $row['reserved_slot_status'],
                $row['reserved_slot_date_end']
            );
        }

        return $reservations;
    }

    public function getAllReservation(): ?array
    //cria uma array com varios objetos reservation
    {
        $sql = 'SELECT
                reserved_slot_id,
                reserved_slot_user_id,
                reserved_slot_slot_id,
                reserved_slot_topic,
                reserved_slot_start_time,
                reserved_slot_end_time,
                reserved_slot_date,
                reserved_slot_date_end,
                reserved_slot_reason,
                reserved_slot_at,
                reserved_slot_status
            FROM `reservation`
            ORDER BY
                CASE
                    WHEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time) >= ? THEN 0
                    ELSE 1
                END ASC,
                CASE
                    WHEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time) >= ?
                    THEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time)
                END DESC,
                CASE
                    WHEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time) < ?
                    THEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time)
                END DESC,
                reserved_slot_id ASC';
        $stmt = $this->pdo->prepare($sql);
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$now, $now, $now]);

        $reservations = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reservations[] = new Reservation(
                (int) $row['reserved_slot_id'],
                (int) $row['reserved_slot_user_id'],
                (int) $row['reserved_slot_slot_id'],
                $row['reserved_slot_topic'],
                $row['reserved_slot_start_time'],
                $row['reserved_slot_end_time'],
                $row['reserved_slot_date'],
                $row['reserved_slot_reason'],
                $row['reserved_slot_at'],
                $row['reserved_slot_status'],
                $row['reserved_slot_date_end']
            );
        }

        return $reservations ?? null;
    }


    /*
    Retorna o ID da reserva mais próxima do momento atual.
    Em caso de empate, prioriza a reserva futura.
    Retorna null quando não há reservas.
    */
    public function getClosestReservation(): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT reserved_slot_id
             FROM `reservation`
             ORDER BY
                ABS(TIMESTAMPDIFF(
                    SECOND,
                    ?,
                    TIMESTAMP(reserved_slot_date, reserved_slot_start_time)
                )) ASC,
                CASE
                    WHEN TIMESTAMP(reserved_slot_date, reserved_slot_start_time) >= ? THEN 0
                    ELSE 1
                END ASC,
                reserved_slot_id ASC
             LIMIT 1'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$now, $now]);
        $reservationId = $stmt->fetchColumn();

        return $reservationId === false ? null : (int) $reservationId;
    }

    function getReservationDatesByRange($startDate, $endDate, $slotId = null, $status = null) : array
    // a função deve retornar datas distintas (Y-m-d) no intervalo com ao menos uma reserva pendente ou confirmada,
    // limitando à sala informada quando $slotId não for null.
    {
        if($status !== null && /*in_array pra verificar em tudo*/!in_array($status, ['pending', 'confirmed','rejected','cancelled'], true)) {
            throw new InvalidArgumentException('Invalid status. Allowed values are "pending" or "confirmed".');
        }
        $sql = 'SELECT
                DISTINCT reserved_slot_date -- retorna apenas datas distintas sem dupe
                FROM `reservation`
                WHERE reserved_slot_date BETWEEN ? AND ?
                '. ($status !== null ? 'AND reserved_slot_status = ?' : '') . ' 
                '. ($slotId !== null ? 'AND reserved_slot_slot_id = ?' : '') . '
                ORDER BY reserved_slot_date ASC';
                //se $status for diferente de null, adiciona a condição AND reserved_slot_status = ? na query
                //se #slotId for diferente de null, adiciona a condição AND reserved_slot_slot_id = ? na query
                $params = [$startDate, $endDate];

                // cada "?" adicionado ao SQL tem o seu valor adicionado a $params logo ao lado
                if ($status !== null) {
                    $sql .= ' AND reserved_slot_status = ?'; //adiciona a condição AND reserved_slot_status = ? na query
                    $params[] = $status; //faz tipo um .append
                }

                if ($slotId !== null) {
                    $sql .= ' AND reserved_slot_slot_id = ?'; //add mais um paramentro no sql
                    $params[] = $slotId; //faz tipo um .append
                }

                $sql .= ' ORDER BY reserved_slot_date ASC'; //finaliza o sql

                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);

                return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
