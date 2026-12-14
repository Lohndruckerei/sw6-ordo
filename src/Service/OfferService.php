<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Ordo\Migration\Migration1795002500Offer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartCalculator;
use Shopware\Core\Checkout\Cart\CartException;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Angebote (Vertrag admin-api.md 1.15, 5.9, KONZEPT E23): aus dem Shopware-Warenkorb der Sitzung (Kunde oder Gast).
 * Preise rechnet Shopware mit Mensuras CartProcessor im SalesChannelContext neu – nie Werte vom Client, nie EK. Das Angebot
 * wird mit Nummer aus `ld_ordo_offer` gespeichert, als PDF privat abgelegt und per Mail mit Link zum gespeicherten Warenkorb
 * verschickt. Der Link stellt den Warenkorb wieder her (Mensura rechnet für die Kundengruppe der Sitzung neu).
 */
class OfferService
{
    public const CONFIG_ACTIVE = 'LdOrdo.config.offerActive';
    public const CONFIG_VALID_DAYS = 'LdOrdo.config.offerValidDays';
    public const PDF_DIR = 'plugins/ld_ordo/offer/';
    public const OPEN_PATH = '/ld-ordo/offer/';
    /** Felder aus `ldMensura`, die ins Angebot dürfen (nie purchasePrices o. Ä.) */
    private const MENSURA_KEYS = ['material', 'format', 'area', 'motifs', 'perMotif', 'options', 'delivery', 'reference', 'configuration'];

    public function __construct(
        private readonly Connection $connection,
        private readonly CartService $cartService,
        private readonly CartCalculator $cartCalculator,
        private readonly NumberRangeValueGeneratorInterface $numberRange,
        private readonly SystemConfigService $config,
        private readonly OfferPdfRenderer $pdfRenderer,
        private readonly OfferMailer $mailer,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly ?TaskService $tasks = null,
    ) {
    }

    /** Stufe 6 (Vertrag 1.26, 5.17.2): Gründe für „Erledigt ohne Bestellung“. */
    public const CLOSE_REASONS = ['lost', 'no_response', 'replaced', 'other'];
    public const CONFIG_FOLLOW_UP_DAYS = 'LdOrdo.config.offerFollowUpDays';
    public const CONFIG_OPEN_GRACE_DAYS = 'LdOrdo.config.offerOpenGraceDays';

    public function active(?string $salesChannelId): bool
    {
        return $this->config->get(self::CONFIG_ACTIVE, $salesChannelId) !== false;
    }

    /**
     * Angebot erstellen (POST /store-api/ld-ordo/offer).
     *
     * @param array{source?: mixed, configuration?: mixed, email?: mixed, send?: mixed} $input
     *
     * @return array{id: string, offer: array<string, mixed>, pdf: string, sent: bool}
     */
    public function create(array $input, SalesChannelContext $context): array
    {
        $lang = OfferRules::language($context->getLanguageInfo()->localeCode);
        $salesChannelId = $context->getSalesChannelId();
        if (!$this->active($salesChannelId)) {
            throw new OfferException(404, OfferException::CODE_NOT_FOUND, OfferRules::text('offer.disabled', $lang));
        }
        $source = ($input['source'] ?? OfferRules::SOURCE_CART) === OfferRules::SOURCE_CONFIGURATION ? OfferRules::SOURCE_CONFIGURATION : OfferRules::SOURCE_CART;
        $customer = $context->getCustomer();
        $email = $customer !== null ? OfferRules::normalizeEmail($customer->getEmail()) : OfferRules::normalizeEmail($input['email'] ?? null);
        if ($email === null) {
            throw new OfferException(400, OfferException::CODE_INVALID, OfferRules::text('offer.email_required', $lang));
        }
        if (!OfferRules::validEmail($email)) {
            throw new OfferException(400, OfferException::CODE_INVALID, OfferRules::text('offer.email_invalid', $lang));
        }
        $sessionKey = OfferRules::sessionKey($context->getToken());
        if ($this->rateLimited($sessionKey, $email)) {
            throw new OfferException(429, OfferException::CODE_RATE_LIMITED, OfferRules::text('offer.rate_limited', $lang, ['limit' => OfferRules::RATE_LIMIT]));
        }

        $cart = $source === OfferRules::SOURCE_CONFIGURATION
            ? $this->configurationCart($input['configuration'] ?? null, $context, $lang)
            : $this->cartService->getCart($context->getToken(), $context);
        $lines = $this->lines($cart, $context->getTaxState() === CartPrice::TAX_STATE_GROSS);
        if ($lines === []) {
            $details = array_values(array_map(static fn ($error) => ['code' => (string) $error->getMessageKey(), 'message' => (string) $error->getMessage()], iterator_to_array($cart->getErrors())));
            throw new OfferException(400, OfferException::CODE_INVALID, OfferRules::text($source === OfferRules::SOURCE_CONFIGURATION ? 'offer.invalid_configuration' : 'offer.empty', $lang), $details);
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone(ComplaintRules::TIMEZONE));
        $date = $now->format('Y-m-d');
        $validDays = $this->config->get(self::CONFIG_VALID_DAYS, $salesChannelId);
        $id = Uuid::randomHex();
        $code = OfferRules::deepLinkCode();
        $number = $this->numberRange->getValue(Migration1795002500Offer::NUMBER_RANGE, $context->getContext(), $salesChannelId);
        $content = OfferRules::build($lines, [
            'number' => $number,
            'date' => $date,
            'validUntil' => OfferRules::validUntil($now, is_numeric($validDays) ? (int) $validDays : null),
            'language' => $context->getLanguageInfo()->localeCode,
            'currency' => $context->getCurrency()->getIsoCode(),
            'customer' => self::customer($customer),
        ]);
        $deepLink = $this->deepLink($salesChannelId, $context->getLanguageId(), $code);
        $pdf = $this->pdfRenderer->render($content, $salesChannelId, $context->getLanguageId(), $context->getContext());
        $pdfPath = self::PDF_DIR . $id . '.pdf';
        $this->privateFilesystem->write($pdfPath, $pdf);

        $this->connection->insert('ld_ordo_offer', [
            'id' => Uuid::fromHexToBytes($id),
            'number' => $number,
            'offer_date' => $date,
            'valid_until' => $content['validUntil'],
            'sales_channel_id' => Uuid::fromHexToBytes($salesChannelId),
            'language_id' => Uuid::fromHexToBytes($context->getLanguageId()),
            'currency_id' => Uuid::fromHexToBytes($context->getCurrencyId()),
            'customer_id' => $customer !== null ? Uuid::fromHexToBytes($customer->getId()) : null,
            'customer_group_id' => Uuid::fromHexToBytes($context->getCurrentCustomerGroup()->getId()),
            'email' => $email,
            'customer_name' => $customer !== null ? self::customerName($customer->getCompany(), $customer->getFirstName(), $customer->getLastName()) : null,
            'source' => $source,
            'status' => OfferRules::STATUS_CREATED,
            'positions' => self::json($content['positions']),
            'totals' => self::json($content['totals']),
            'content' => self::json($content),
            'line_items' => self::json(array_values(array_filter(array_map(OfferRules::restoreData(...), $lines)))),
            'net_total' => $content['totals']['net'],
            'gross_total' => $content['totals']['gross'],
            'deep_link_code' => $code,
            'session_key' => $sessionKey,
            'pdf_path' => $pdfPath,
            'history' => self::json([OfferRules::historyEntry('created', $now, $customer !== null ? 'customer' : 'guest', ['source' => $source])]),
            'created_at' => self::utc($now),
        ]);

        $offer = $content + ['deepLink' => $deepLink];
        $sent = false;
        if (($input['send'] ?? true) !== false) {
            $sent = $this->sendMail($id, $offer, $email, $pdf, $salesChannelId, $context->getLanguageId(), $customer !== null ? 'customer' : 'guest');
        }

        return ['id' => $id, 'offer' => $offer + ['status' => $sent ? OfferRules::STATUS_SENT : OfferRules::STATUS_CREATED, 'sent' => $sent, 'email' => $email], 'pdf' => $pdf, 'sent' => $sent];
    }

    /**
     * Angebot über den Code lesen (Seite hinter dem Link): Kundenansicht ohne Mail-Adresse; Kundendaten nur, wenn das
     * Angebot für einen angemeldeten Kunden erstellt wurde.
     *
     * @return array<string, mixed>
     */
    public function view(string $code, SalesChannelContext $context): array
    {
        $row = $this->byCode($code, $context);
        $content = self::decode($row['content']);
        // Anschrift nur für den Kunden selbst – ein weitergeleiteter Link zeigt keine Kundendaten
        $own = $row['customer_id'] !== null && $context->getCustomer() !== null && Uuid::fromBytesToHex($row['customer_id']) === $context->getCustomer()->getId();
        if (!$own) {
            $content['customer'] = null;
        }

        return OfferRules::customerView($content, (string) $row['status'], self::today(), $this->deepLink($context->getSalesChannelId(), $context->getLanguageId(), $code));
    }

    /** PDF über den Code (Storefront-Download). @return array{pdf: string, filename: string} */
    public function pdfByCode(string $code, SalesChannelContext $context): array
    {
        $row = $this->byCode($code, $context);

        return ['pdf' => $this->pdf($row), 'filename' => OfferRules::filename((string) $row['number'], (string) self::decode($row['content'])['language'])];
    }

    /**
     * Warenkorb aus dem Angebot wiederherstellen. Ist der Warenkorb nicht leer und `replace` nicht gesetzt, geschieht nichts
     * (`needsConfirmation`). Danach rechnet Shopware/Mensura für die Kundengruppe der Sitzung neu; Abweichungen und
     * abgelaufene Angebote kommen als Hinweise zurück (nur Hinweis, kein Sperren).
     *
     * @return array{restored: bool, needsConfirmation: bool, number: string, dropped: int, priceChanged: bool, expired: bool, offerNet: float, cartNet: float, messages: list<array{code: string, message: string}>}
     */
    public function restore(string $code, bool $replace, SalesChannelContext $context): array
    {
        $row = $this->byCode($code, $context);
        $lang = OfferRules::language($context->getLanguageInfo()->localeCode);
        $content = self::decode($row['content']);
        $offerId = Uuid::fromBytesToHex($row['id']);
        $number = (string) $row['number'];
        $offerNet = (float) $row['net_total'];
        $result = ['restored' => false, 'needsConfirmation' => false, 'number' => $number, 'dropped' => 0, 'priceChanged' => false, 'expired' => false, 'offerNet' => $offerNet, 'cartNet' => 0.0, 'messages' => []];

        $cart = $this->cartService->getCart($context->getToken(), $context);
        if ($cart->getLineItems()->count() > 0 && !$replace) {
            return ['needsConfirmation' => true] + $result;
        }
        if ($cart->getLineItems()->count() > 0) {
            $cart = $this->cartService->createNew($context->getToken());
        }

        $items = [];
        foreach (self::decode($row['line_items']) as $data) {
            if (!\is_array($data) || !\is_string($data['productId'] ?? null) || !Uuid::isValid($data['productId'])) {
                continue;
            }
            $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $data['productId'], max(1, (int) ($data['quantity'] ?? 1)));
            $item->setStackable(true);
            $item->setRemovable(true);
            if (\is_array($data['configuration'] ?? null)) {
                $item->setPayloadValue('ldMensura', ['configuration' => $data['configuration']]);
            }
            $item->setPayloadValue(OfferRules::PAYLOAD_KEY, ['offerId' => $offerId, 'number' => $number]);
            $items[] = $item;
        }
        try {
            $cart = $items !== [] ? $this->cartService->add($cart, $items, $context) : $cart;
            if ($replace) {
                // Ersetzen heißt: danach nur die neuen Positionen (Shop-Test 09.12.: ohne diesen Schritt doppelt)
                $newIds = array_map(static fn (LineItem $item) => $item->getId(), $items);
                $foreign = [];
                foreach ($cart->getLineItems() as $lineItem) {
                    if (!\in_array($lineItem->getId(), $newIds, true) && $lineItem->isRemovable()) {
                        $foreign[] = $lineItem->getId();
                    }
                }
                if ($foreign !== []) {
                    $cart = $this->cartService->removeItems($cart, $foreign, $context);
                }
            }
        } catch (CartException $e) {
            $this->logger->warning('Ordo: Angebot konnte nicht in den Warenkorb übernommen werden', ['offer' => $number, 'exception' => $e->getMessage()]);
        }

        $restoredLines = array_filter(
            $this->lines($cart, $context->getTaxState() === CartPrice::TAX_STATE_GROSS),
            static fn (array $line) => ($line['offerId'] ?? null) === $offerId,
        );
        $cartNet = round(array_sum(array_column($restoredLines, 'net')), 2);
        $dropped = max(0, \count($items) - \count($restoredLines));
        $expired = OfferRules::expired((string) $row['valid_until'], self::today());
        $priceChanged = $restoredLines !== [] && OfferRules::priceChanged($offerNet, $cartNet);
        $currency = (string) ($content['currency'] ?? 'EUR');

        $messages = [];
        if ($restoredLines !== []) {
            $messages[] = ['code' => 'ld-ordo.offer.restored', 'message' => OfferRules::text('offer.restored', $lang, ['number' => $number])];
        }
        if ($dropped > 0) {
            $messages[] = ['code' => 'ld-ordo.offer.items_dropped', 'message' => OfferRules::text('offer.items_dropped', $lang, ['count' => $dropped])];
        }
        if ($expired) {
            $messages[] = ['code' => 'ld-ordo.offer.expired', 'message' => OfferRules::text('offer.expired', $lang, ['number' => $number, 'date' => OfferRules::date((string) $row['valid_until'], $lang)])];
        }
        if ($priceChanged) {
            $messages[] = ['code' => 'ld-ordo.offer.price_changed', 'message' => OfferRules::text('offer.price_changed', $lang, [
                'number' => $number,
                'offer' => OfferRules::money($offerNet, $currency, $lang),
                'cart' => OfferRules::money($cartNet, $currency, $lang),
            ])];
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->appendHistory($offerId, OfferRules::historyEntry('opened', $now, $context->getCustomer() !== null ? 'customer' : 'guest', array_filter([
            'replace' => $replace, 'dropped' => $dropped, 'priceChanged' => $priceChanged, 'cartNet' => $cartNet,
        ], static fn ($v) => $v !== false && $v !== 0)), [
            'opened_at' => $row['opened_at'] ?? self::utc($now),
            'status' => \in_array($row['status'], [OfferRules::STATUS_CREATED, OfferRules::STATUS_SENT], true) ? OfferRules::STATUS_OPENED : $row['status'],
        ]);

        return ['restored' => $restoredLines !== [], 'needsConfirmation' => false, 'number' => $number, 'dropped' => $dropped, 'priceChanged' => $priceChanged, 'expired' => $expired, 'offerNet' => $offerNet, 'cartNet' => $cartNet, 'messages' => $messages];
    }

    /**
     * Bestelleingang: Positionen mit `ldOrdoOffer` im Payload verbinden das Angebot mit der Bestellung (Vertrag 5.9.2).
     * Wirft nie – ein Fehler darf die Bestellung nicht stören.
     */
    public function afterOrderPlaced(string $orderId, Context $context): void
    {
        try {
            $rows = $this->connection->fetchAllAssociative(
                "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(payload, '$.ldOrdoOffer.offerId')) AS offer_id
                   FROM order_line_item
                  WHERE order_id = :order AND version_id = :version AND JSON_EXTRACT(payload, '$.ldOrdoOffer.offerId') IS NOT NULL",
                ['order' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes($context->getVersionId())],
            );
            foreach ($rows as $row) {
                $offerId = strtolower((string) $row['offer_id']);
                if (!Uuid::isValid($offerId)) {
                    continue;
                }
                $offer = $this->connection->fetchAssociative('SELECT number, order_id FROM ld_ordo_offer WHERE id = :id', ['id' => Uuid::fromHexToBytes($offerId)]);
                if ($offer === false) {
                    continue;
                }
                $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                $this->appendHistory($offerId, OfferRules::historyEntry('ordered', $now, 'customer', ['orderId' => $orderId]), [
                    'order_id' => Uuid::fromHexToBytes($orderId),
                    'status' => OfferRules::STATUS_ORDERED,
                    'ordered_at' => self::utc($now),
                ]);
                $this->tasks?->resolveByRef(TaskRules::FOLLOW_UP, 'offer', $offerId, 'Angebot bestellt');
                $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(id)) FROM ld_ordo_order WHERE order_id = :order', ['order' => Uuid::fromHexToBytes($orderId)]);
                if (\is_string($ordoOrderId) && $ordoOrderId !== '') {
                    $this->orderFileService->log($ordoOrderId, 'offer_ordered', 'Aus Angebot ' . $offer['number'], ['offerId' => $offerId, 'number' => $offer['number']], $context);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Angebot konnte nicht mit der Bestellung verbunden werden', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Admin: Liste (Vertrag 5.9.4) mit Suche über Nummer, Mail, Kundennummer und Name; neueste zuerst.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function list(?string $term, ?string $status, int $page, int $limit, bool $open = false, bool $followUpDue = false, ?string $sort = null): array
    {
        $page = max(1, $page);
        $limit = min(200, max(1, $limit));
        $where = ['1 = 1'];
        $params = [];
        $term = trim((string) $term);
        if ($term !== '') {
            $where[] = '(o.number LIKE :term OR o.email LIKE :term OR c.customer_number LIKE :term OR CONCAT(c.first_name, \' \', c.last_name) LIKE :term OR c.company LIKE :term)';
            $params['term'] = '%' . addcslashes($term, '%_\\') . '%';
        }
        $today = self::today();
        if ($status === OfferRules::STATUS_EXPIRED) {
            $where[] = "o.status NOT IN ('ordered', 'closed') AND o.valid_until < :today";
            $params['today'] = $today;
        } elseif (\is_string($status) && \in_array($status, OfferRules::STATUSES, true)) {
            $where[] = 'o.status = :status';
            $params['status'] = $status;
            if ($status !== OfferRules::STATUS_ORDERED && $status !== OfferRules::STATUS_CLOSED) {
                $where[] = 'o.valid_until >= :today';
                $params['today'] = $today;
            }
        }
        $followUp = "(SELECT MIN(t.due_at) FROM ld_ordo_task t WHERE t.offer_id = o.id AND t.type = 'follow_up' AND t.status = 'open')";
        if ($open) {
            // offen (5.17.2): erstellt mit Mail, gesendet, geöffnet; abgelaufene noch `offerOpenGraceDays` Tage
            $where[] = "o.status IN ('created', 'sent', 'opened') AND o.email IS NOT NULL AND o.valid_until >= :grace";
            $grace = $this->config->get(self::CONFIG_OPEN_GRACE_DAYS);
            $params['grace'] = (new \DateTimeImmutable($today))->modify('-' . (is_numeric($grace) ? max(0, (int) $grace) : 30) . ' days')->format('Y-m-d');
        }
        if ($followUpDue) {
            $where[] = $followUp . ' <= :nowUtc';
            $params['nowUtc'] = self::utc(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        }
        $order = match ($sort) {
            'followUpAt' => 'ISNULL(follow_up_at), follow_up_at, o.valid_until',
            'validUntil' => 'o.valid_until, o.created_at DESC',
            'date' => 'o.created_at DESC',
            default => $open ? 'ISNULL(follow_up_at), follow_up_at, o.valid_until' : 'o.created_at DESC',
        };
        $from = 'FROM ld_ordo_offer o LEFT JOIN customer c ON c.id = o.customer_id WHERE ' . implode(' AND ', $where);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $params);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.id)) AS id, o.number, o.offer_date, o.valid_until, o.status, o.email, o.source, o.net_total, o.gross_total,
                    LOWER(HEX(o.customer_id)) AS customer_id, c.customer_number, c.first_name, c.last_name, c.company,
                    LOWER(HEX(o.order_id)) AS order_id, o.sent_at, o.opened_at, o.ordered_at, o.created_at, JSON_UNQUOTE(JSON_EXTRACT(o.content, \'$.currency\')) AS currency,
                    o.customer_name, o.closed_reason, o.closed_note, o.closed_at, o.closed_by, ' . $followUp . ' AS follow_up_at,
                    (SELECT LOWER(HEX(t.id)) FROM ld_ordo_task t WHERE t.offer_id = o.id AND t.type = \'follow_up\' AND t.status = \'open\' ORDER BY t.due_at LIMIT 1) AS follow_up_task_id,
                    (SELECT od.order_number FROM `order` od WHERE od.id = o.order_id AND od.version_id = UNHEX(\'' . Defaults::LIVE_VERSION . '\')) AS order_number '
            . $from . ' ORDER BY ' . $order . ' LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params,
        );

        return ['items' => array_map(fn (array $row) => $this->listItem($row, $today), $rows), 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /** @return array<string, mixed>|null Admin: Angebot mit Positionen, Summen, Verlauf */
    public function detail(string $id): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        $customer = $row['customer_id'] !== null ? $this->connection->fetchAssociative('SELECT customer_number, first_name, last_name, company FROM customer WHERE id = :id', ['id' => $row['customer_id']]) : false;
        $content = self::decode($row['content']);
        $orderNumber = $row['order_id'] !== null ? $this->connection->fetchOne('SELECT order_number FROM `order` WHERE id = :id AND version_id = :v', ['id' => $row['order_id'], 'v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]) : false;

        return $this->listItem([
            'id' => Uuid::fromBytesToHex($row['id']),
            'number' => $row['number'], 'offer_date' => $row['offer_date'], 'valid_until' => $row['valid_until'], 'status' => $row['status'],
            'email' => $row['email'], 'source' => $row['source'], 'net_total' => $row['net_total'], 'gross_total' => $row['gross_total'],
            'customer_id' => $row['customer_id'] !== null ? Uuid::fromBytesToHex($row['customer_id']) : null,
            'customer_number' => $customer['customer_number'] ?? null, 'first_name' => $customer['first_name'] ?? null,
            'last_name' => $customer['last_name'] ?? null, 'company' => $customer['company'] ?? null,
            'order_id' => $row['order_id'] !== null ? Uuid::fromBytesToHex($row['order_id']) : null,
            'sent_at' => $row['sent_at'], 'opened_at' => $row['opened_at'], 'ordered_at' => $row['ordered_at'], 'created_at' => $row['created_at'],
            'currency' => $content['currency'] ?? null,
            'customer_name' => $row['customer_name'] ?? null, 'closed_reason' => $row['closed_reason'] ?? null,
            'closed_note' => $row['closed_note'] ?? null, 'closed_at' => $row['closed_at'] ?? null, 'closed_by' => $row['closed_by'] ?? null,
            'follow_up_at' => ($followUp = $this->tasks?->openByRef(TaskRules::FOLLOW_UP, 'offer', Uuid::fromBytesToHex($row['id']))[0] ?? null) !== null
                ? $this->connection->fetchOne('SELECT due_at FROM ld_ordo_task WHERE id = :id', ['id' => Uuid::fromHexToBytes($followUp['id'])]) : null,
            'follow_up_task_id' => $followUp['id'] ?? null,
            'order_number' => \is_string($orderNumber) ? $orderNumber : null,
        ], self::today()) + [
            'orderNumber' => \is_string($orderNumber) ? $orderNumber : null,
            'language' => $content['language'] ?? null,
            'positions' => $content['positions'] ?? [],
            'totals' => $content['totals'] ?? null,
            'notices' => $content['notices'] ?? [],
            'deepLink' => $this->deepLink(Uuid::fromBytesToHex($row['sales_channel_id']), Uuid::fromBytesToHex($row['language_id']), (string) $row['deep_link_code']),
            'history' => \is_string($row['history']) ? self::decode($row['history']) : [],
        ];
    }

    /** @return array{pdf: string, filename: string}|null */
    public function pdfById(string $id): ?array
    {
        $row = $this->row($id);

        return $row === null ? null : ['pdf' => $this->pdf($row), 'filename' => OfferRules::filename((string) $row['number'], (string) self::decode($row['content'])['language'])];
    }

    /**
     * Admin: Mail erneut senden (optional an eine andere Adresse), Verlauf mit Benutzer.
     *
     * @return array<string, mixed>|null null = unbekannt
     */
    public function resend(string $id, mixed $email, Context $context): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        $email = OfferRules::normalizeEmail($email) ?? OfferRules::normalizeEmail($row['email']);
        if (!OfferRules::validEmail($email)) {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        $salesChannelId = Uuid::fromBytesToHex($row['sales_channel_id']);
        $languageId = Uuid::fromBytesToHex($row['language_id']);
        $offer = self::decode($row['content']) + ['deepLink' => $this->deepLink($salesChannelId, $languageId, (string) $row['deep_link_code'])];
        $sent = $this->sendMail(Uuid::fromBytesToHex($row['id']), $offer, (string) $email, $this->pdf($row), $salesChannelId, $languageId, $this->orderFileService->userName($context) ?? 'admin', true);
        if (!$sent) {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Die Mail konnte nicht versendet werden (Mail-Vorlage „Ordo: Angebot“ und Mailversand prüfen).');
        }

        return $this->detail($id);
    }

    /** @param array<string, mixed> $offer */
    private function sendMail(string $id, array $offer, string $email, string $pdf, string $salesChannelId, string $languageId, string $by, bool $resend = false): bool
    {
        try {
            $sent = $this->mailer->send($offer, $email, $pdf, $salesChannelId, $languageId);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Angebotsmail fehlgeschlagen', ['offer' => $offer['number'] ?? null, 'exception' => $e->getMessage()]);
            $sent = false;
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $status = $this->connection->fetchOne('SELECT status FROM ld_ordo_offer WHERE id = :id', ['id' => Uuid::fromHexToBytes($id)]);
        $this->appendHistory($id, OfferRules::historyEntry($sent ? ($resend ? 'resent' : 'sent') : 'send_failed', $now, $by, ['email' => $email]), $sent ? [
            'sent_at' => self::utc($now),
            'status' => $status === OfferRules::STATUS_CREATED ? OfferRules::STATUS_SENT : $status,
        ] : []);
        if ($sent && !$resend) {
            $this->scheduleFollowUp($id, (string) ($offer['number'] ?? ''));
        }

        return $sent;
    }

    /** @param array<string, mixed> $set */
    private function appendHistory(string $id, array $entry, array $set): void
    {
        $assignments = ["history = JSON_ARRAY_APPEND(COALESCE(history, JSON_ARRAY()), '$', CAST(:entry AS JSON))", 'updated_at = :now'];
        $params = ['id' => Uuid::fromHexToBytes($id), 'entry' => self::json($entry), 'now' => self::utc(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))];
        foreach ($set as $column => $value) {
            $assignments[] = $column . ' = :' . $column;
            $params[$column] = $value;
        }
        $this->connection->executeStatement('UPDATE ld_ordo_offer SET ' . implode(', ', $assignments) . ' WHERE id = :id', $params);
    }

    private function rateLimited(string $sessionKey, string $email): bool
    {
        $since = self::utc(new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')));
        $bySession = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_ordo_offer WHERE session_key = :key AND created_at >= :since', ['key' => $sessionKey, 'since' => $since]);
        $byEmail = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_ordo_offer WHERE email = :email AND created_at >= :since', ['email' => $email, 'since' => $since]);

        return OfferRules::rateLimited($bySession, $byEmail);
    }

    /** Eigener Warenkorb nur für diese Konfiguration (der aktuelle Warenkorb bleibt unberührt, nichts wird gespeichert). */
    private function configurationCart(mixed $configuration, SalesChannelContext $context, string $lang): Cart
    {
        $productId = \is_array($configuration) ? strtolower((string) ($configuration['productId'] ?? '')) : '';
        if (!Uuid::isValid($productId)) {
            throw new OfferException(400, OfferException::CODE_INVALID, OfferRules::text('offer.invalid_configuration', $lang));
        }
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $productId, 1);
        $item->setStackable(true);
        $item->setRemovable(true);
        $item->setPayloadValue('ldMensura', ['configuration' => $configuration]);
        $cart = new Cart(Uuid::randomHex());
        $cart->add($item);

        return $this->cartCalculator->calculate($cart, $context);
    }

    /**
     * Gerechnete Produktzeilen des Warenkorbs (OfferRules „line“); andere Arten (Rabatte, Zuschläge) gehören nicht ins Angebot.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(Cart $cart, bool $grossState): array
    {
        $lines = [];
        foreach ($cart->getLineItems() as $item) {
            if ($item->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE || $item->getPrice() === null) {
                continue;
            }
            $price = $item->getPrice();
            $taxes = [];
            foreach ($price->getCalculatedTaxes() as $tax) {
                $taxes[] = ['rate' => $tax->getTaxRate(), 'amount' => $tax->getTax()];
            }
            $mensura = $item->getPayloadValue('ldMensura');
            $offerRef = $item->hasPayloadValue(OfferRules::PAYLOAD_KEY) ? $item->getPayloadValue(OfferRules::PAYLOAD_KEY) : null;
            $deliveryDate = $item->hasPayloadValue('ldDeliveryDate') ? $item->getPayloadValue('ldDeliveryDate') : null;
            $lines[] = [
                'id' => $item->getId(),
                'label' => (string) $item->getLabel(),
                'productId' => (string) $item->getReferencedId(),
                'productNumber' => $item->hasPayloadValue('productNumber') ? (string) $item->getPayloadValue('productNumber') : '',
                'quantity' => $item->getQuantity(),
                'net' => OfferRules::net($price->getTotalPrice(), $taxes, $grossState),
                'taxes' => $taxes,
                'mensura' => \is_array($mensura) && \is_array($mensura['configuration'] ?? null) ? array_intersect_key($mensura, array_flip(self::MENSURA_KEYS)) : null,
                'deliveryDate' => \is_string($deliveryDate) ? $deliveryDate : null,
                'offerId' => \is_array($offerRef) ? ($offerRef['offerId'] ?? null) : null,
            ];
        }

        return $lines;
    }

    /** @return array<string, mixed> */
    private function byCode(string $code, SalesChannelContext $context): array
    {
        $lang = OfferRules::language($context->getLanguageInfo()->localeCode);
        $code = strtolower($code);
        if (!$this->active($context->getSalesChannelId())) {
            throw new OfferException(404, OfferException::CODE_NOT_FOUND, OfferRules::text('offer.disabled', $lang));
        }
        $row = OfferRules::validCode($code)
            ? $this->connection->fetchAssociative('SELECT * FROM ld_ordo_offer WHERE deep_link_code = :code AND sales_channel_id = :sc', ['code' => $code, 'sc' => Uuid::fromHexToBytes($context->getSalesChannelId())])
            : false;
        if ($row === false) {
            throw new OfferException(404, OfferException::CODE_NOT_FOUND, OfferRules::text('offer.not_found', $lang));
        }

        return $row;
    }

    /** @return array<string, mixed>|null */
    private function row(string $id): ?array
    {
        $id = strtolower($id);
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT * FROM ld_ordo_offer WHERE id = :id', ['id' => Uuid::fromHexToBytes($id)]);

        return $row === false ? null : $row;
    }

    /** gespeichertes PDF, sonst aus dem gespeicherten Inhalt neu (z. B. nach verlorenem Dateisystem) */
    private function pdf(array $row): string
    {
        $path = (string) ($row['pdf_path'] ?? '');
        try {
            if ($path !== '' && $this->privateFilesystem->fileExists($path)) {
                return $this->privateFilesystem->read($path);
            }
        } catch (\Throwable) {
        }

        return $this->pdfRenderer->render(self::decode($row['content']), Uuid::fromBytesToHex($row['sales_channel_id']), Uuid::fromBytesToHex($row['language_id']), Context::createDefaultContext());
    }

    /** Absolute Adresse des Links (Domain des Verkaufskanals, bevorzugt in der Sprache des Angebots). */
    private function deepLink(string $salesChannelId, string $languageId, string $code): string
    {
        $url = $this->connection->fetchOne(
            "SELECT url FROM sales_channel_domain WHERE sales_channel_id = :sc ORDER BY language_id = :lang DESC, url LIKE 'https:%' DESC, created_at LIMIT 1",
            ['sc' => Uuid::fromHexToBytes($salesChannelId), 'lang' => Uuid::fromHexToBytes($languageId)],
        );

        return rtrim(\is_string($url) ? $url : '', '/') . self::OPEN_PATH . $code;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function listItem(array $row, string $today): array
    {
        $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));

        return [
            'id' => $row['id'],
            'number' => $row['number'],
            'date' => $row['offer_date'],
            'validUntil' => $row['valid_until'],
            'status' => OfferRules::effectiveStatus((string) $row['status'], (string) $row['valid_until'], $today),
            'email' => $row['email'],
            'source' => $row['source'],
            'currency' => $row['currency'] ?? null,
            'netTotal' => (float) $row['net_total'],
            'grossTotal' => (float) $row['gross_total'],
            'customer' => $row['customer_id'] !== null ? [
                'id' => $row['customer_id'],
                'customerNumber' => $row['customer_number'],
                'name' => $name !== '' ? $name : null,
                'company' => $row['company'] ?: null,
            ] : null,
            'orderId' => $row['order_id'],
            'sentAt' => self::atom($row['sent_at']),
            'openedAt' => self::atom($row['opened_at']),
            'orderedAt' => self::atom($row['ordered_at']),
            'createdAt' => self::atom($row['created_at']),
            // Stufe 6 (5.17.2)
            'customerName' => ($row['customer_name'] ?? null) ?: ($row['company'] ?? null ?: ($name !== '' ? $name : null)),
            'totalNet' => (float) $row['net_total'],
            'expired' => (string) $row['valid_until'] < $today && $row['status'] !== OfferRules::STATUS_ORDERED,
            'closedReason' => $row['closed_reason'] ?? null,
            'closedNote' => $row['closed_note'] ?? null,
            'closedAt' => self::atom($row['closed_at'] ?? null),
            'closedBy' => $row['closed_by'] ?? null,
            'followUpAt' => self::atom($row['follow_up_at'] ?? null),
            'followUpTaskId' => $row['follow_up_task_id'] ?? null,
            'orderNumber' => $row['order_number'] ?? null,
        ];
    }

    /**
     * Angebot erledigt ohne Bestellung (5.17.2): Grund Pflicht, `note` Pflicht bei `other`; offene Wiedervorlagen werden erledigt.
     *
     * @return array<string, mixed>|null
     */
    public function close(string $id, mixed $reason, mixed $note, Context $context): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        $note = \is_string($note) ? mb_substr(trim($note), 0, 1000) : '';
        if (!\is_string($reason) || !\in_array($reason, self::CLOSE_REASONS, true)) {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Bitte einen Grund wählen.');
        }
        if ($reason === 'other' && $note === '') {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Bitte kurz beschreiben, warum das Angebot erledigt ist.');
        }
        if ($row['status'] === OfferRules::STATUS_ORDERED) {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Das Angebot ist schon bestellt.');
        }
        $user = $this->orderFileService->userName($context) ?? 'admin';
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->appendHistory($id, OfferRules::historyEntry('closed', $now, $user, ['reason' => $reason, 'note' => $note]), [
            'status' => 'closed', 'closed_reason' => $reason, 'closed_note' => $note !== '' ? $note : null,
            'closed_at' => self::utc($now), 'closed_by' => $user,
        ]);
        $this->tasks?->resolveByRef(TaskRules::FOLLOW_UP, 'offer', $id, 'Angebot erledigt');

        return $this->detail($id);
    }

    /** Wieder öffnen: Status `opened`, wenn der Kunde es geöffnet hatte, sonst `sent` bzw. `created`. @return array<string, mixed>|null */
    public function reopen(string $id, mixed $note, Context $context): ?array
    {
        $row = $this->row($id);
        if ($row === null) {
            return null;
        }
        if ($row['status'] !== 'closed') {
            throw new OfferException(400, 'LD_ORDO__INVALID', 'Das Angebot ist nicht erledigt.');
        }
        $status = $row['opened_at'] !== null ? OfferRules::STATUS_OPENED : ($row['sent_at'] !== null ? OfferRules::STATUS_SENT : OfferRules::STATUS_CREATED);
        $this->appendHistory($id, OfferRules::historyEntry('reopened', new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $this->orderFileService->userName($context) ?? 'admin', ['note' => \is_string($note) ? mb_substr(trim($note), 0, 1000) : null]), [
            'status' => $status, 'closed_reason' => null, 'closed_note' => null, 'closed_at' => null, 'closed_by' => null,
        ]);

        return $this->detail($id);
    }

    /**
     * Angebote, aus denen Positionen einer Bestellung stammen (5.17.2, Payload `ldOrdoOffer`).
     *
     * @return list<array<string, mixed>>
     */
    public function forOrder(string $orderId): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(o.id)) AS id, o.number, o.offer_date, o.valid_until, o.net_total,
                    GROUP_CONCAT(LOWER(HEX(li.id))) AS line_item_ids
               FROM order_line_item li
               JOIN ld_ordo_offer o ON o.id = UNHEX(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(li.payload, '$.ldOrdoOffer.offerId')), '-', ''))
              WHERE li.order_id = :order AND li.version_id = :live AND JSON_EXTRACT(li.payload, '$.ldOrdoOffer.offerId') IS NOT NULL
              GROUP BY o.id ORDER BY o.number",
            ['order' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return array_map(static fn (array $row): array => [
            'id' => $row['id'], 'number' => $row['number'], 'date' => $row['offer_date'], 'validUntil' => $row['valid_until'],
            'totalNet' => (float) $row['net_total'], 'lineItemIds' => array_values(array_filter(explode(',', (string) $row['line_item_ids']))),
        ], $rows);
    }

    /** Bestellung einer Akte (`ld_ordo_order.order_id`), sonst null. */
    public function orderIdOfFile(string $ordoOrderId): ?string
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $orderId = $this->connection->fetchOne('SELECT LOWER(HEX(order_id)) FROM ld_ordo_order WHERE id = :id', ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);

        return \is_string($orderId) && $orderId !== '' ? $orderId : null;
    }

    /** Wiedervorlage nach dem ersten Versand, wenn `offerFollowUpDays` > 0 (5.17.2). */
    private function scheduleFollowUp(string $id, string $number): void
    {
        $days = $this->config->get(self::CONFIG_FOLLOW_UP_DAYS);
        if ($this->tasks === null || !is_numeric($days) || (int) $days <= 0 || $this->tasks->openByRef(TaskRules::FOLLOW_UP, 'offer', $id) !== []) {
            return;
        }
        try {
            $this->tasks->createManual(TaskRules::FOLLOW_UP, null, null, [
                'offerId' => $id,
                'dueAt' => new \DateTimeImmutable('+' . (int) $days . ' days'),
            ], ['text' => 'Angebot ' . $number . ' nachfassen', 'offerNumber' => $number, 'automatic' => true], null, Context::createDefaultContext());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Wiedervorlage zum Angebot nicht angelegt', ['offer' => $number, 'exception' => $e->getMessage()]);
        }
    }

    private static function customerName(?string $company, ?string $firstName, ?string $lastName): ?string
    {
        $company = trim((string) $company);
        $name = $company !== '' ? $company : trim(trim((string) $firstName) . ' ' . trim((string) $lastName));

        return $name !== '' ? mb_substr($name, 0, 255) : null;
    }

    /** Empfänger nur bei angemeldetem Kunden mit Konto (Gastkonten zählen nicht): Rechnungsadresse. @return array<string, mixed>|null */
    private static function customer(?CustomerEntity $customer): ?array
    {
        if ($customer === null || $customer->getGuest()) {
            return null;
        }
        $address = $customer->getActiveBillingAddress() ?? $customer->getDefaultBillingAddress();

        return [
            'customerNumber' => $customer->getCustomerNumber(),
            'company' => ($address?->getCompany() ?: $customer->getCompany()) ?: null,
            'name' => trim($customer->getFirstName() . ' ' . $customer->getLastName()),
            'address' => [
                'street' => (string) $address?->getStreet(),
                'additionalAddressLine1' => $address?->getAdditionalAddressLine1(),
                'zipcode' => (string) $address?->getZipcode(),
                'city' => (string) $address?->getCity(),
                'country' => (string) ($address?->getCountry()?->getTranslation('name') ?? $address?->getCountry()?->getName() ?? ''),
            ],
        ];
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(ComplaintRules::TIMEZONE)))->format('Y-m-d');
    }

    private static function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    private static function atom(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return array<mixed> */
    private static function decode(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($value) ? $value : [];
    }
}
