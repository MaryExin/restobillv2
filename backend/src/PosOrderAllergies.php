<?php
declare(strict_types=1);

/** Separate allergy history; callers prepare the table before their transaction. */
final class PosOrderAllergies
{
    public const TABLE = 'tbl_pos_order_allergy_logs';

    public static function normalize(mixed $value): string
    {
        if ($value === null) return '';
        if (!is_string($value) || !preg_match('//u', $value)) {
            throw new InvalidArgumentException('allergy_notes must be valid text.', 400);
        }
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > 1000) {
            throw new InvalidArgumentException('Allergy notes must be 1000 characters or fewer.', 400);
        }
        return $value;
    }

    private static function run(PDO|mysqli $db, string $sql, array $params, bool $read = false): array
    {
        $statement = $db->prepare($sql);
        if ($statement === false) throw new RuntimeException('Unable to prepare allergy log.');
        if ($db instanceof PDO) {
            $statement->execute($params);
            return $read ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
        }
        try {
            $statement->bind_param(str_repeat('s', count($params)), ...$params);
            if (!$statement->execute()) throw new RuntimeException('Unable to save allergy log.');
            if (!$read) return [];
            $result = $statement->get_result();
            if ($result === false) throw new RuntimeException('Unable to read allergy log.');
            try { return $result->fetch_all(MYSQLI_ASSOC); }
            finally { $result->free(); }
        } finally { $statement->close(); }
    }

    public static function current(PDO|mysqli $db, string $category, string $unit, string $transaction, bool $lock = false): string
    {
        $rows = self::run($db, "SELECT allergy_notes FROM tbl_pos_order_allergy_logs
            WHERE category_code=? AND unit_code=? AND transaction_id=? AND event_type='current'
            ORDER BY id DESC LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$category, $unit, $transaction], true);
        return (string)($rows[0]['allergy_notes'] ?? '');
    }

    public static function qr(PDO $db, string $category, string $unit, string $order): string
    {
        $rows = self::run($db, "SELECT allergy_notes FROM tbl_pos_order_allergy_logs
            WHERE category_code=? AND unit_code=? AND qr_order_id=? AND event_type='submission' LIMIT 1",
            [$category, $unit, $order], true);
        return (string)($rows[0]['allergy_notes'] ?? '');
    }

    private static function insert(PDO|mysqli $db, string $category, string $unit, ?string $transaction,
        ?string $order, string $source, string $event, string $notes, ?string $customer, ?string $user): void
    {
        self::run($db, 'INSERT INTO tbl_pos_order_allergy_logs
            (category_code,unit_code,transaction_id,qr_order_id,source,event_type,allergy_notes,customer_name,recorded_by,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)', [$category, $unit, $transaction, $order, $source, $event,
            $notes !== '' ? $notes : null, $customer ?: null, $user ?: null, date('Y-m-d H:i:s')]);
    }

    public static function submitQr(PDO $db, string $category, string $unit, string $order, string $notes, string $customer): void
    {
        if ($notes !== '') self::insert($db, $category, $unit, null, $order, 'QR', 'submission', $notes, $customer, null);
    }

    /** Called while the POS header is locked. Blank QR batches never clear allergies. */
    public static function acceptQr(PDO $db, string $category, string $unit, string $order, string $transaction, string $user): string
    {
        $notes = self::qr($db, $category, $unit, $order);
        $current = self::current($db, $category, $unit, $transaction, true);
        if ($notes === '') return $current;
        self::run($db, "UPDATE tbl_pos_order_allergy_logs SET transaction_id=?
            WHERE category_code=? AND unit_code=? AND qr_order_id=? AND event_type='submission'",
            [$transaction, $category, $unit, $order]);
        // Each declaration stays intact, including internal line breaks. Compare
        // against the current snapshot's separate declarations, not substrings.
        if (str_contains("\n\n" . $current . "\n\n", "\n\n" . $notes . "\n\n")) return $current;
        $combined = $current === '' ? $notes : $current . "\n\n" . $notes;
        self::insert($db, $category, $unit, $transaction, $order, 'QR', 'current', $combined, null, $user);
        return $combined;
    }

    /** Missing input preserves old clients; an explicit blank appends a clear event. */
    public static function savePos(PDO|mysqli $db, string $category, string $unit, string $transaction, array $input, string $user): string
    {
        $current = self::current($db, $category, $unit, $transaction, true);
        if (!array_key_exists('allergy_notes', $input)) return $current;
        $notes = self::normalize($input['allergy_notes']);
        if (array_key_exists('original_allergy_notes', $input)) {
            $original = $input['original_allergy_notes'];
            if (!is_string($original) || trim($original) !== $current) {
                throw new RuntimeException('Customer allergies changed since this order was opened. Reload the order before saving.', 409);
            }
        }
        if ($notes !== $current) self::insert($db, $category, $unit, $transaction, null, 'POS', 'current', $notes, null, $user);
        return $notes;
    }
}
