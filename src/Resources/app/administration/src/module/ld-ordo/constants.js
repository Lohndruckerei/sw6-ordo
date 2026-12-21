/**
 * Positionsstatus (gleich wie PHP Service/PositionState). Darstellung nach DESIGN.md: nie nur Farbe.
 */
export const BLOCKING = ['awaiting_info', 'awaiting_artwork', 'artwork_rejected', 'awaiting_approval', 'awaiting_payment', 'on_hold'];
export const FINISHED = ['shipped', 'delivered', 'cancelled'];
export const ALL_STATES = [
    'new', 'awaiting_info', 'awaiting_artwork', 'artwork_check', 'artwork_rejected', 'awaiting_approval', 'awaiting_payment',
    'released', 'supplier_ordered', 'in_production', 'ready_to_ship', 'shipped', 'delivered', 'on_hold', 'cancelled',
];
export const OPEN = ALL_STATES.filter((state) => !FINISHED.includes(state));

/** Status des Design-Bausteins ldd-status je Positionsstatus. */
export function designState(technicalName) {
    if (technicalName === 'on_hold') {
        return 'err';
    }
    if (technicalName === 'cancelled') {
        return 'off';
    }
    return BLOCKING.includes(technicalName) ? 'warn' : 'ok';
}

/** Arbeitsbereiche (gleich wie PHP PositionState::AREAS); chef sieht alle offenen Positionen. */
export const AREAS = {
    chef: { privilege: 'ld_ordo.chef', icon: 'regular-chart-line', states: OPEN },
    service: { privilege: 'ld_ordo.service', icon: 'regular-headset', states: ['new', 'awaiting_info', 'awaiting_payment', 'released', 'supplier_ordered', 'on_hold'] },
    artwork: { privilege: 'ld_ordo.artwork', icon: 'regular-file-search', states: ['awaiting_artwork', 'artwork_check', 'artwork_rejected', 'awaiting_approval'] },
    production: { privilege: 'ld_ordo.production', icon: 'regular-cog', states: ['released', 'in_production'] },
    shipping: { privilege: 'ld_ordo.shipping', icon: 'regular-truck', states: ['ready_to_ship'] },
};

/** „Abschließen“ je Status (PositionState::COMPLETE). */
export const COMPLETE = { artwork_check: 'release', released: 'start_production', in_production: 'ready', ready_to_ship: 'ship' };

export const MOVE_PREFIX = 'move_';

/**
 * Name eines Positionsstatus in der Sprache der Administration. `translated.name` der Status-Maschine folgt der
 * Inhaltssprache (Standardsprache des Shops, oft Englisch), nicht der Sprache der Oberfläche – daher zuerst das
 * Snippet `ld-ordo.states.<technicalName>` (gleich PHP PositionState::STATES), sonst der Name der Status-Maschine.
 */
export function stateLabel(vm, state) {
    const technicalName = typeof state === 'string' ? state : state?.technicalName;
    const key = `ld-ordo.states.${technicalName}`;
    if (technicalName && vm.$te(key)) {
        return vm.$tc(key);
    }
    return (typeof state === 'object' && (state?.translated?.name || state?.name)) || technicalName || '';
}

/**
 * „Best.-Nr. - Pos.“ einer Position (Vertrag 1.9, 5.6), z. B. „269453 - 1“. Kommt als Laufzeitfeld `positionNumber` vom Kern;
 * fehlt es (ältere Antwort), wird es aus Bestellnummer und Position der obersten Bestellposition gebildet.
 */
export function positionNumber(position, orderNumber = null) {
    if (position?.positionNumber) {
        return position.positionNumber;
    }
    const number = orderNumber || position?.ordoOrder?.order?.orderNumber || '';
    const index = position?.positionIndex ?? (position?.orderLineItem?.parentId ? null : position?.orderLineItem?.position);
    return number && index >= 1 ? `${number} - ${index}` : number;
}

/** Nummer und Bezeichnung für Dialoge und Hinweise: „269453 - 1 · Flyer A5“. */
export function positionTitle(position, orderNumber = null) {
    const number = positionNumber(position, orderNumber);
    const label = position?.orderLineItem?.label || position?.label || '';
    return [number, label].filter(Boolean).join(' · ');
}

/**
 * Snippet-Schlüssel der Aufgabenart (unter `ld-ordo.tasks.types`). G-21 (Gesamttest 21.12.): „Daten fehlen“ nach einer
 * unbeantworteten Fehlermeldung (Proba-Status `customer_action`) heißt „Kunde reagiert nicht auf Fehlermeldung“.
 */
export function taskTypeKey(type, data = null) {
    return type === 'artwork_missing' && data?.status === 'customer_action' ? 'artwork_customer_action' : type;
}

/** G-14: Vorkasse (Shopware `payment_prepayment` oder eine eigene Zahlart mit „prepayment“ im technischen Namen). */
export function isPrepaymentMethod(technicalName) {
    return /prepayment|vorkasse/i.test(String(technicalName || ''));
}
