/**
 * Texte des Protokolls (ld_ordo_event) für die Akte (lo-order-file) und die Seitenleiste „Auftrag“ (lo-order-panel,
 * Vertrag 1.20, 5.11). Als Methoden eingebunden (`methods: { ...eventMethods }`); die Komponente liefert selbst
 * `positionLabel(positionId)` und `stateName(technicalName)`.
 */
export const eventMethods = {
    archiveKind(kind) {
        const key = `ld-ordo.archive.kinds.${kind}`;
        return this.$te(key) ? this.$tc(key) : kind;
    },

    eventText(event) {
        const payload = event.payload || {};
        if (event.type === 'state_changed') {
            return this.$tc('ld-ordo.events.state_changed', {
                position: this.positionLabel(event.positionId),
                from: this.stateName(payload.from),
                to: this.stateName(payload.to),
            });
        }
        if (['supplier_order_confirmed', 'supplier_order_shipped', 'supplier_order_rejected'].includes(event.type)) {
            return this.$tc(`ld-ordo.events.${event.type}`, {
                number: payload.number || '',
                supplier: payload.supplier || '',
                details: this.replyDetails(event.type, payload),
            });
        }
        if (['supplier_order_sent', 'supplier_order_failed', 'supplier_order_cancelled', 'supplier_order_cancel_failed'].includes(event.type)) {
            return this.$tc(`ld-ordo.events.${event.type}`, { number: payload.number || '', supplier: payload.supplier || '' });
        }
        if (['archive_stored', 'archive_read', 'archive_deleted'].includes(event.type)) {
            return this.$tc(`ld-ordo.events.${event.type}`, {
                position: this.positionLabel(event.positionId),
                kind: payload.kind ? this.archiveKind(payload.kind) : '',
                version: payload.version ?? '',
                count: payload.count ?? 0,
            });
        }
        if (['task_created', 'task_done', 'task_snoozed'].includes(event.type)) {
            const typeKey = `ld-ordo.tasks.types.${payload.type}`;
            const position = event.positionId ? this.positionLabel(event.positionId) : '';
            return this.$tc(`ld-ordo.events.${event.type}`, {
                type: this.$te(typeKey) ? this.$tc(typeKey) : (payload.type || ''),
                position: position ? ` – „${position}“` : (payload.supplier ? ` – ${payload.supplier}` : ''),
                until: this.formatDateTime(payload.until),
            });
        }
        if (event.type === 'shipping_reset') {
            // Vertrag 1.7: Details (Status, Abschluss, Grund) stehen in event.message darunter
            const position = this.positionLabel(event.positionId);
            return `${this.$tc('ld-ordo.events.shipping_reset')}${position ? ` – „${position}“` : ''}`;
        }
        if (event.type === 'stage_changed') {
            // Stand je Position (Vertrag 5.2): message = Name des neuen Stands
            const reason = payload.reason ? ` – ${payload.reason}` : '';
            return this.$tc(`ld-ordo.events.stage_changed_${payload.source === 'manual' ? 'manual' : 'automatic'}`, {
                position: this.positionLabel(event.positionId),
                stage: event.message || payload.technicalName || '',
                reason,
            });
        }
        if (event.type === 'assigned') {
            const target = payload.target === 'internal'
                ? this.$tc('ld-ordo.assignment.internal')
                : (payload.supplier || this.$tc('ld-ordo.assignment.unknownSupplier'));
            return this.$tc('ld-ordo.events.assigned', {
                position: this.positionLabel(event.positionId),
                target: payload.target ? target : this.$tc('ld-ordo.assignment.open'),
                source: payload.source ? this.$tc(`ld-ordo.assignment.source.${payload.source}`) : '',
            });
        }
        return this.$tc(`ld-ordo.events.${event.type}`, { count: payload.positions ?? 0 });
    },

    /** Zusatz zu Lieferanten-Antworten (LieferLotse 0.19.0): Termin, Referenz, Sendungen, Fehlertext. */
    replyDetails(type, payload) {
        const parts = [];
        if (type === 'supplier_order_confirmed') {
            if (payload.deliveryDate) {
                parts.push(this.$tc('ld-ordo.eventDetails.deliveryDate', 0, { date: this.formatDate(payload.deliveryDate) }));
            }
            if (payload.reference) {
                parts.push(this.$tc('ld-ordo.eventDetails.reference', 0, { reference: payload.reference }));
            }
        } else if (type === 'supplier_order_shipped') {
            const tracking = [payload.carrier, (payload.trackingCodes || []).join(', ')].filter(Boolean).join(': ');
            if (tracking) {
                parts.push(tracking);
            }
            parts.push(this.$tc('ld-ordo.eventDetails.shipped', payload.positions ?? 0, { count: payload.positions ?? 0 }));
            if (payload.partial) {
                parts.push(this.$tc('ld-ordo.eventDetails.partial', payload.partial, { count: payload.partial }));
            }
            if (payload.alreadyShipped) {
                parts.push(this.$tc('ld-ordo.eventDetails.alreadyShipped', payload.alreadyShipped, { count: payload.alreadyShipped }));
            }
            if (payload.skipped?.length) {
                parts.push(this.$tc('ld-ordo.eventDetails.skipped', payload.skipped.length, { count: payload.skipped.length }));
            }
        } else if (payload.errorCode) {
            parts.push(payload.errorCode);
        }
        if (payload.matchedBy === 'fallback') {
            parts.push(this.$tc('ld-ordo.eventDetails.fallback'));
        }
        return parts.length ? ` – ${parts.join(' · ')}` : '';
    },

    formatDate(value) {
        return value ? Shopware.Utils.format.date(value, { hour: undefined, minute: undefined }) : '–';
    },

    formatDateTime(value) {
        return value ? Shopware.Utils.format.date(value) : '';
    },
};
