<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Reklamationen (F29 a, Vertrag admin-api.md 1.10, 5.7): Regeln ohne Datenbank – Schlüssel, Status und erlaubte
 * Wechsel, Nummern `REKLA[n]_<Best.-Nr. - Pos.>`, Fristen in Werktagen, Beträge netto/brutto, Prüfung von Eingaben
 * und Dateien. Gespeichert wird in ComplaintService.
 */
final class ComplaintRules
{
    public const PREFIX = 'REKLA';

    // Status (5.7.2)
    public const SUBMITTED = 'submitted';
    public const SUPPLIER_NOTIFIED = 'supplier_notified';
    public const SUPPLIER_DECIDED = 'supplier_decided';
    public const IN_REVIEW = 'in_review';
    public const WAITING_FOR_CUSTOMER = 'waiting_for_customer';
    public const DECIDED = 'decided';
    public const EXECUTING = 'executing';
    public const RESOLVED = 'resolved';

    public const STATES = [
        self::SUBMITTED, self::SUPPLIER_NOTIFIED, self::SUPPLIER_DECIDED, self::IN_REVIEW,
        self::WAITING_FOR_CUSTOMER, self::DECIDED, self::EXECUTING, self::RESOLVED,
    ];

    // Aktionen (Routen bzw. Automatik)
    public const NOTIFY_SUPPLIER = 'notify_supplier';
    public const SUPPLIER_DECISION = 'supplier_decision';
    public const REVIEW = 'review';
    public const REQUEST_INFO = 'request_info';
    public const CUSTOMER_REPLY = 'customer_reply';
    public const RESUME = 'resume';
    public const DECIDE = 'decide';
    public const EXECUTE = 'execute';
    public const FINISH = 'finish';
    public const RESOLVE = 'resolve';
    public const REOPEN = 'reopen';
    /** keine Statusänderung, aber in allowedActions (Arbeitsplatz) */
    public const UPDATE = 'update';
    public const COMMENT = 'comment';
    public const REPLACEMENT = 'replacement';
    public const SETTLE = 'settle';

    /** Aktion => [von-Status, nach-Status]; `null` = bleibt. */
    public const TRANSITIONS = [
        self::NOTIFY_SUPPLIER => [[self::SUBMITTED, self::SUPPLIER_NOTIFIED], self::SUPPLIER_NOTIFIED],
        self::SUPPLIER_DECISION => [[self::SUPPLIER_NOTIFIED, self::SUPPLIER_DECIDED], self::SUPPLIER_DECIDED],
        self::REVIEW => [[self::SUBMITTED, self::SUPPLIER_DECIDED], self::IN_REVIEW],
        self::REQUEST_INFO => [[self::IN_REVIEW], self::WAITING_FOR_CUSTOMER],
        self::CUSTOMER_REPLY => [[self::WAITING_FOR_CUSTOMER], self::IN_REVIEW],
        self::RESUME => [[self::WAITING_FOR_CUSTOMER], self::IN_REVIEW],
        self::DECIDE => [[self::IN_REVIEW, self::SUPPLIER_DECIDED], self::DECIDED],
        self::EXECUTE => [[self::DECIDED], self::EXECUTING],
        self::FINISH => [[self::DECIDED, self::EXECUTING], self::RESOLVED],
        self::RESOLVE => [[self::SUBMITTED, self::SUPPLIER_NOTIFIED, self::SUPPLIER_DECIDED, self::IN_REVIEW, self::WAITING_FOR_CUSTOMER, self::DECIDED, self::EXECUTING], self::RESOLVED],
        self::REOPEN => [[self::RESOLVED], self::IN_REVIEW],
    ];

    /** Zeitpunkt des ersten Erreichens je Status (5.7.2). */
    public const TIMESTAMPS = [
        self::SUBMITTED => 'submittedAt',
        self::SUPPLIER_NOTIFIED => 'supplierNotifiedAt',
        self::SUPPLIER_DECIDED => 'supplierDecidedAt',
        self::IN_REVIEW => 'reviewStartedAt',
        self::DECIDED => 'decidedAt',
        self::EXECUTING => 'executionStartedAt',
        self::RESOLVED => 'resolvedAt',
    ];

    // Stabile Schlüssel (5.7.1) – nie umbenennen
    public const PROBLEM_TYPES = ['transport_damage', 'print_error', 'wrong_item', 'wrong_quantity', 'other', 'wrong_config'];
    public const PROPOSAL_TYPES = ['reproduction', 'price_reduction', 'credit_full'];
    public const RESOLUTIONS = ['reproduction', 'price_reduction', 'credit_full', 'rejected'];
    public const ORIGINS = ['portal', 'storefront', 'staff'];
    public const CHANNELS = ['portal', 'storefront', 'phone', 'mail', 'other'];
    public const VISIBILITIES = ['internal', 'customer'];
    public const SUPPLIER_RESULTS = ['accepted', 'partial', 'rejected'];

    /** Frist je Schadensart: Einstellung (5.7.3); fehlt = keine Frist. */
    public const DEADLINE_KIND = [
        'transport_damage' => 'transport',
        'print_error' => 'print',
        'wrong_item' => 'print',
        'wrong_config' => 'print',
        'wrong_quantity' => 'print',
    ];
    public const DEFAULT_TRANSPORT_DAYS = 1;
    public const DEFAULT_PRINT_DAYS = 2;
    public const TIMEZONE = 'Europe/Berlin';

    // Dateien (5.7.4)
    public const MAX_FILES = 10;
    public const MAX_FILES_TOTAL = 30;
    public const MAX_SIZE = 20 * 1024 * 1024;
    public const CHUNK_SIZE = 5 * 1024 * 1024;
    public const FILE_TYPES = ['jpg', 'png', 'heic', 'pdf'];
    public const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'heic' => 'image/heic', 'pdf' => 'application/pdf'];
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'heic', 'heif', 'pdf'];
    public const UPLOAD_HOURS = 24;

    public const MAX_TEXT = 5000;
    public const MAX_REASON = 500;

    /**
     * Referenz je Position: erste Reklamation `REKLA_270001 - 1`, zweite `REKLA2_270001 - 1` (Zähler im Präfix).
     */
    public static function reference(string $positionNumber, int $counter): string
    {
        if ($counter < 1) {
            throw new \InvalidArgumentException('counter < 1');
        }

        return self::PREFIX . ($counter > 1 ? (string) $counter : '') . '_' . $positionNumber;
    }

    /**
     * Nummer der Reklamation = Referenz der ersten betroffenen Position (kleinste Pos.).
     *
     * @param list<array{reference: string, positionIndex: ?int}> $positions
     */
    public static function number(array $positions): string
    {
        if ($positions === []) {
            throw new \InvalidArgumentException('keine Positionen');
        }
        usort($positions, static fn (array $a, array $b): int => ($a['positionIndex'] ?? \PHP_INT_MAX) <=> ($b['positionIndex'] ?? \PHP_INT_MAX));

        return $positions[0]['reference'];
    }

    /**
     * Nächster Status für eine Aktion, sonst DomainException (→ 400 LD_ORDO__INVALID).
     *
     * @param array{supplierPositions?: bool, reason?: ?string, resolution?: ?string, allSuppliersAnswered?: bool, allSuppliersNotified?: bool} $facts
     */
    public static function next(string $state, string $action, array $facts = []): string
    {
        $rule = self::TRANSITIONS[$action] ?? null;
        if ($rule === null || !\in_array($state, $rule[0], true)) {
            throw new \DomainException(\sprintf('Aktion „%s“ ist im Status „%s“ nicht erlaubt.', $action, $state));
        }
        $reason = trim((string) ($facts['reason'] ?? ''));
        $supplier = (bool) ($facts['supplierPositions'] ?? false);
        switch ($action) {
            case self::NOTIFY_SUPPLIER:
                if (!$supplier) {
                    throw new \DomainException('Keine Position beim Lieferanten – keine Mängelrüge nötig.');
                }
                break;
            case self::SUPPLIER_DECISION:
                // bei mehreren Lieferanten erst, wenn alle gemeldeten geantwortet haben
                if (!($facts['allSuppliersAnswered'] ?? true)) {
                    return $state === self::SUPPLIER_DECIDED ? self::SUPPLIER_DECIDED : self::SUPPLIER_NOTIFIED;
                }
                break;
            case self::REVIEW:
                if ($state === self::SUBMITTED && $supplier && $reason === '') {
                    throw new \DomainException('Ohne Mängelrüge prüfen: bitte einen Grund angeben.');
                }
                break;
            case self::RESUME:
            case self::RESOLVE:
            case self::REOPEN:
                if ($reason === '') {
                    throw new \DomainException('Bitte einen Grund angeben.');
                }
                break;
            case self::DECIDE:
                if ($reason === '') {
                    throw new \DomainException('Bitte die Entscheidung begründen.');
                }
                break;
            case self::EXECUTE:
                if (($facts['resolution'] ?? null) === 'rejected') {
                    throw new \DomainException('Abgelehnte Reklamationen werden nicht ausgeführt.');
                }
                break;
        }

        return $rule[1];
    }

    /**
     * Aktionen, die der Arbeitsplatz anbietet (ohne Rechteprüfung; die macht die Route).
     *
     * @param array{supplierPositions?: bool, resolution?: ?string, settled?: bool, replacementRequested?: bool, allSuppliersNotified?: bool} $facts
     *
     * @return list<string>
     */
    public static function allowedActions(string $state, array $facts = []): array
    {
        $supplier = (bool) ($facts['supplierPositions'] ?? false);
        $actions = [self::COMMENT];
        if ($state !== self::RESOLVED) {
            $actions[] = self::UPDATE;
        }
        foreach (self::TRANSITIONS as $action => [$from]) {
            if (!\in_array($state, $from, true) || \in_array($action, [self::EXECUTE, self::FINISH, self::CUSTOMER_REPLY], true)) {
                continue;
            }
            if ($action === self::NOTIFY_SUPPLIER && (!$supplier || ($state === self::SUPPLIER_NOTIFIED && ($facts['allSuppliersNotified'] ?? true)))) {
                continue;
            }
            $actions[] = $action;
        }
        $resolution = $facts['resolution'] ?? null;
        if (\in_array($state, [self::DECIDED, self::EXECUTING], true)) {
            if ($resolution === 'reproduction' && !($facts['replacementRequested'] ?? false)) {
                $actions[] = self::REPLACEMENT;
            }
            if (\in_array($resolution, ['price_reduction', 'credit_full'], true) && !($facts['settled'] ?? false)) {
                $actions[] = self::SETTLE;
            }
        }

        return $actions;
    }

    /** Was der Kunde sieht (5.7.2). */
    public static function customerStatus(string $state, ?string $resolution): string
    {
        return match ($state) {
            self::SUBMITTED => 'submitted',
            self::WAITING_FOR_CUSTOMER => 'waiting_for_customer',
            self::DECIDED => $resolution === 'rejected' ? 'rejected' : 'accepted',
            self::EXECUTING => 'accepted',
            self::RESOLVED => $resolution === 'rejected' ? 'rejected' : 'resolved',
            default => 'in_review',
        };
    }

    /**
     * Ende der Meldefrist (Datum) oder null (keine Frist). Werktage ab dem Tag nach `receivedAt`: Mo–Fr ohne gesetzliche
     * Feiertage (F32 a; bundesweit bzw. mit Bundesland aus der Einstellung, HolidayRules) und ohne weitere freie Tage.
     * Beispiele: erhalten Fr 4.12., 2 Werktage → Di 8.12.; erhalten Mi 1.4.2026 (vor Ostern), 2 Werktage → Do 2.4., Di 7.4.
     *
     * Ab Vertrag 1.29 (5.19) kommt `$isWorkday` aus dem Arbeitstage-Kalender (`work`); ohne ihn gilt die Regel von HolidayRules.
     *
     * @param list<string> $extraHolidays aus HolidayRules::extra()
     * @param (callable(\DateTimeImmutable): bool)|null $isWorkday
     */
    public static function deadline(string $problemType, string $receivedAt, int $transportDays = self::DEFAULT_TRANSPORT_DAYS, int $printDays = self::DEFAULT_PRINT_DAYS, string $holidayRegion = HolidayRules::NATIONWIDE, array $extraHolidays = [], ?callable $isWorkday = null): ?string
    {
        $kind = self::DEADLINE_KIND[$problemType] ?? null;
        if ($kind === null) {
            return null;
        }
        $days = max(0, $kind === 'transport' ? $transportDays : $printDays);
        $date = self::date($receivedAt);
        while ($days > 0) {
            $date = $date->modify('+1 day');
            if ($isWorkday !== null ? $isWorkday($date) : HolidayRules::isWorkday($date, $holidayRegion, $extraHolidays)) {
                --$days;
            }
        }

        return $date->format('Y-m-d');
    }

    /** Nach der Frist eingegangen? Frist endet am Ende des Tages (deutsche Zeit). */
    public static function late(?string $deadline, \DateTimeInterface $submittedAt): bool
    {
        if ($deadline === null) {
            return false;
        }
        $end = new \DateTimeImmutable($deadline . ' 23:59:59', new \DateTimeZone(self::TIMEZONE));

        return $submittedAt > $end;
    }

    public const NOT_SHIPPED = 'not_shipped';
    public const NOT_COMPLAINABLE_CANCELLED = 'cancelled';
    public const FULLY_COMPLAINED = 'fully_complained';

    /** Stände, ab denen (auch nur teilweise) versendet ist (Vertrag 1.16, 5.7.13a). */
    public const SHIPPED_STAGES = ['shipping_partially_shipped', 'shipping_shipped'];

    /**
     * Ist eine Position beim Kunden reklamierbar? null = ja, sonst der Grund (Vertrag 1.16, 5.7.13a): versendet (Status
     * `shipped`/`delivered`, Stand „Teilweise“ bzw. „Komplett versendet“ oder Bereich `done`), nicht storniert, nicht
     * schon mit der ganzen Menge in offenen Reklamationen.
     */
    public static function notComplainableReason(?string $state, ?string $stage, ?string $stageArea, int $quantity, int $complained): ?string
    {
        if ($state === PositionState::CANCELLED) {
            return self::NOT_COMPLAINABLE_CANCELLED;
        }
        $shipped = \in_array($state, [PositionState::SHIPPED, PositionState::DELIVERED], true)
            || \in_array($stage, self::SHIPPED_STAGES, true) || $stageArea === 'done';
        if (!$shipped) {
            return self::NOT_SHIPPED;
        }

        return $complained >= max(1, $quantity) ? self::FULLY_COMPLAINED : null;
    }

    /** Datum `YYYY-MM-DD` prüfen (auch aus einem Zeitstempel), sonst InvalidArgumentException. */
    public static function date(mixed $value, ?string $field = null): \DateTimeImmutable
    {
        if (!\is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m) !== 1) {
            throw new ComplaintInputException('Datum erwartet (JJJJ-MM-TT).', $value === null || $value === '' ? ComplaintInputException::REQUIRED : ComplaintInputException::INVALID_VALUE, $field);
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[1], new \DateTimeZone(self::TIMEZONE));
        if ($date === false || $date->format('Y-m-d') !== $m[1]) {
            throw new ComplaintInputException('Ungültiges Datum.', ComplaintInputException::INVALID_VALUE, $field);
        }

        return $date;
    }

    /**
     * Netto/Brutto aus einer Eingabe; Faktor = Brutto/Netto der betroffenen Positionen (mehrere Steuersätze anteilig).
     *
     * @return array{net: float, gross: float}|null
     */
    public static function amounts(mixed $net, mixed $gross, float $linesNet, float $linesGross): ?array
    {
        $net = self::number2($net);
        $gross = self::number2($gross);
        if ($net === null && $gross === null) {
            return null;
        }
        if ($net !== null && $gross !== null) {
            throw new \InvalidArgumentException('Betrag bitte entweder netto oder brutto angeben.');
        }
        $factor = $linesNet > 0 ? $linesGross / $linesNet : 1.0;
        if ($net !== null) {
            return ['net' => $net, 'gross' => round($net * $factor, 2)];
        }

        return ['net' => round($gross / ($factor > 0 ? $factor : 1.0), 2), 'gross' => $gross];
    }

    /** @return array{net: float, gross: float, currency: ?string}|null */
    public static function money(?float $net, ?float $gross, ?string $currency): ?array
    {
        return $net === null && $gross === null ? null : ['net' => $net ?? 0.0, 'gross' => $gross ?? 0.0, 'currency' => $currency];
    }

    /**
     * Vorschlag bzw. Entscheidung prüfen: `price_reduction` mit genau einem von Betrag/Prozent, sonst beides leer.
     *
     * @param array{net: float, gross: float}|null $amounts
     *
     * @return array{amounts: ?array{net: float, gross: float}, percent: ?float}
     */
    public static function valueFor(string $type, ?array $amounts, mixed $percent, float $maxGross): array
    {
        $percent = self::number2($percent);
        if ($type !== 'price_reduction') {
            if ($amounts !== null || $percent !== null) {
                throw new \InvalidArgumentException('Betrag oder Prozent nur bei Preisnachlass.');
            }

            return ['amounts' => null, 'percent' => null];
        }
        if (($amounts === null) === ($percent === null)) {
            throw new \InvalidArgumentException('Preisnachlass: bitte Betrag oder Prozent angeben (eines von beiden).');
        }
        if ($percent !== null && ($percent <= 0 || $percent > 100)) {
            throw new \InvalidArgumentException('Prozent zwischen 0 und 100.');
        }
        if ($amounts !== null && ($amounts['gross'] <= 0 || ($maxGross > 0 && $amounts['gross'] > $maxGross + 0.005))) {
            throw new \InvalidArgumentException('Betrag größer als der Wert der reklamierten Positionen.');
        }

        return ['amounts' => $amounts, 'percent' => $percent];
    }

    /** Pflichttext kürzen und prüfen. */
    public static function text(mixed $value, string $field, bool $required = true, int $max = self::MAX_TEXT): ?string
    {
        if ($value === null || (\is_string($value) && trim($value) === '')) {
            if ($required) {
                throw new ComplaintInputException(\sprintf('Feld „%s“ fehlt.', $field), ComplaintInputException::REQUIRED, $field);
            }

            return null;
        }
        if (!\is_string($value)) {
            throw new ComplaintInputException(\sprintf('Feld „%s“ muss Text sein.', $field), ComplaintInputException::INVALID_VALUE, $field);
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw new ComplaintInputException(\sprintf('Feld „%s“: höchstens %d Zeichen.', $field, $max), ComplaintInputException::INVALID_VALUE, $field);
        }

        return $value;
    }

    public static function key(mixed $value, array $allowed, string $field, bool $required = true): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!\is_string($value) || !\in_array($value, $allowed, true)) {
            throw new ComplaintInputException(\sprintf('Feld „%s“: erlaubt sind %s.', $field, implode(', ', $allowed)), $value === null || $value === '' ? ComplaintInputException::REQUIRED : ComplaintInputException::INVALID_VALUE, $field);
        }

        return $value;
    }

    /**
     * Positionen beim Anlegen: Menge 1 … (Menge − schon offen reklamiert), jede Position höchstens einmal.
     *
     * @param mixed                                                    $input [{positionId, quantity}]
     * @param array<string, array{quantity: int, complained: int}> $available positionId => Mengen
     *
     * @return array<string, int> positionId => Menge
     */
    public static function positions(mixed $input, array $available): array
    {
        if (!\is_array($input) || $input === []) {
            throw new ComplaintInputException('Bitte mindestens eine Position wählen.', ComplaintInputException::REQUIRED, 'positions');
        }
        $result = [];
        foreach (array_values($input) as $n => $row) {
            $id = \is_array($row) && \is_string($row['positionId'] ?? null) ? strtolower($row['positionId']) : null;
            $quantity = \is_array($row) ? ($row['quantity'] ?? null) : null;
            if ($id === null || !isset($available[$id])) {
                throw new ComplaintInputException('Position gehört nicht zu diesem Auftrag.', ComplaintInputException::POSITION_UNKNOWN, "positions.$n.positionId");
            }
            if (isset($result[$id])) {
                throw new ComplaintInputException('Position doppelt angegeben.', ComplaintInputException::INVALID_VALUE, "positions.$n.positionId");
            }
            if (!\is_int($quantity) || $quantity < 1) {
                throw new ComplaintInputException('Menge mindestens 1.', ComplaintInputException::QUANTITY_INVALID, "positions.$n.quantity");
            }
            $free = $available[$id]['quantity'] - $available[$id]['complained'];
            if ($quantity > $free) {
                throw new ComplaintInputException(\sprintf('Menge höchstens %d (schon offen reklamiert: %d).', max(0, $free), $available[$id]['complained']), ComplaintInputException::QUANTITY_INVALID, "positions.$n.quantity");
            }
            $result[$id] = $quantity;
        }

        return $result;
    }

    /** Dateityp am Inhalt (Kopf der Datei): jpg, png, heic, pdf oder null. */
    public static function fileType(string $head): ?string
    {
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (str_starts_with($head, '%PDF-')) {
            return 'pdf';
        }
        if (\strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp'
            && \in_array(substr($head, 8, 4), ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'], true)) {
            return 'heic';
        }

        return null;
    }

    /**
     * Upload anmelden prüfen (Größe, Endung). 413 bzw. 415 entscheidet der Aufrufer am Code.
     *
     * @return array{fileName: string, size: int, chunks: int}
     */
    public static function uploadPlan(mixed $fileName, mixed $size): array
    {
        if (!\is_string($fileName) || trim($fileName) === '' || mb_strlen($fileName) > 255) {
            throw new \InvalidArgumentException('fileName');
        }
        if (!\is_int($size) || $size < 1) {
            throw new \InvalidArgumentException('size');
        }
        if ($size > self::MAX_SIZE) {
            throw new \LengthException('Datei größer als 20 MB.');
        }
        if (!\in_array(strtolower(pathinfo($fileName, \PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            throw new \UnexpectedValueException('Erlaubt sind JPG, PNG, HEIC/HEIF und PDF.');
        }

        return ['fileName' => self::cleanFileName($fileName), 'size' => $size, 'chunks' => (int) ceil($size / self::CHUNK_SIZE)];
    }

    /** Anzahl der Dateien je Einreichung und je Reklamation. */
    public static function assertFileCount(int $new, int $existing, bool $customer): void
    {
        if ($customer && $new < 1 && $existing === 0) {
            throw new ComplaintInputException('Bitte mindestens ein Foto anhängen.', ComplaintInputException::UPLOAD_MISSING, 'uploadIds');
        }
        if ($new > self::MAX_FILES) {
            throw new ComplaintInputException(\sprintf('Höchstens %d Dateien auf einmal.', self::MAX_FILES), ComplaintInputException::INVALID_VALUE, 'uploadIds');
        }
        if ($new + $existing > self::MAX_FILES_TOTAL) {
            throw new ComplaintInputException(\sprintf('Höchstens %d Dateien je Reklamation.', self::MAX_FILES_TOTAL), ComplaintInputException::INVALID_VALUE, 'uploadIds');
        }
    }

    public static function cleanFileName(string $fileName): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', trim($fileName)) ?? 'datei';

        return mb_substr($name, 0, 255);
    }

    /** Alle Lieferanten der Lieferanten-Positionen gemeldet bzw. beantwortet? */
    public static function suppliersDone(array $supplierIds, array $notices, string $field): bool
    {
        foreach (array_unique($supplierIds) as $supplierId) {
            if (($notices[$supplierId][$field] ?? null) === null) {
                return false;
            }
        }

        return true;
    }

    private static function number2(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (\is_string($value) && is_numeric($value)) {
            $value = (float) $value;
        }
        if (!\is_int($value) && !\is_float($value)) {
            throw new \InvalidArgumentException('Zahl erwartet.');
        }

        return round((float) $value, 2);
    }

    /** Anlegen als eigene „Aktion“ für tasks(). */
    public const CREATE = 'create';

    /**
     * Aufgaben je Aktion (5.7.11, eine je Art und Reklamation): `raise` legt an (schon offene bleibt), `resolve` erledigt.
     * `complaint_review` ab Anlage, Kundenantwort und Wiederöffnen bis zur Entscheidung; `complaint_supplier_answer` nach
     * der Mängelrüge bis alle Lieferanten geantwortet haben; Abschließen erledigt alle.
     *
     * @return array{raise: list<string>, resolve: list<string>}
     */
    public static function tasks(string $action, string $to): array
    {
        $all = [TaskRules::COMPLAINT_REVIEW, TaskRules::COMPLAINT_SUPPLIER_ANSWER, TaskRules::COMPLAINT_EXECUTE, TaskRules::COMPLAINT_REFUND_OPEN];

        return match ($action) {
            self::CREATE, self::CUSTOMER_REPLY, self::REOPEN => ['raise' => [TaskRules::COMPLAINT_REVIEW], 'resolve' => []],
            self::NOTIFY_SUPPLIER => ['raise' => [TaskRules::COMPLAINT_SUPPLIER_ANSWER], 'resolve' => []],
            self::SUPPLIER_DECISION => ['raise' => [], 'resolve' => $to === self::SUPPLIER_DECIDED ? [TaskRules::COMPLAINT_SUPPLIER_ANSWER] : []],
            self::DECIDE => ['raise' => [], 'resolve' => $to === self::RESOLVED ? $all : [TaskRules::COMPLAINT_REVIEW, TaskRules::COMPLAINT_SUPPLIER_ANSWER]],
            self::RESOLVE, self::FINISH => ['raise' => [], 'resolve' => $all],
            default => ['raise' => [], 'resolve' => []],
        };
    }
}
