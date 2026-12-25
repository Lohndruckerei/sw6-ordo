/**
 * Regeln des Auftragswegs in der Akte (Vertrag 1.22, admin-api.md 5.13), ohne Shopware-Abhängigkeit, damit sie sich mit
 * `node --test` prüfen lassen (tests/Arbeitsplatz/order-path.test.mjs).
 */

/** Aktionen, die einen eigenen Dialog brauchen (Ziel, Arbeitsplatz, „Job anhalten“) statt nur eines Grundes. */
export const FORM_ACTIONS = ['back', 'move', 'problem'];

/** Ordos Fachaktionen, die der Server selbst ausführt. */
export const ORDO_SPECIFIC = ['specific:stock_ok', 'specific:stock_missing'];

/** Text aus `label` (Text oder `{ 'de-DE', 'en-GB' }`) in der Sprache des Benutzers. */
export function labelOf(label, locale = 'de-DE') {
    if (!label) {
        return '';
    }
    if (typeof label === 'string') {
        return label;
    }

    return label[locale] || label['de-DE'] || label['en-GB'] || Object.values(label)[0] || '';
}

/**
 * Schritte für `ldd-order-path`: `{ key, label, state, hint, to }`. `stationRoute(stationId)` liefert das Ziel der ersten
 * passenden Station (Sprung), sonst ohne `to`.
 */
export function pathSteps(steps, locale = 'de-DE', stationRoute = null) {
    return (steps || []).map((step) => {
        const stationId = (step.stationIds || [])[0] || null;
        const to = stationId && typeof stationRoute === 'function' ? stationRoute(stationId) : null;
        const hint = [step.hint, step.by, step.at ? String(step.at).slice(0, 10) : null].filter(Boolean).join(' · ');

        return { key: step.key, label: labelOf(step.label, locale), state: step.state || 'planned', hint: hint || null, ...(to ? { to } : {}) };
    });
}

/**
 * Knöpfe für `ldd-station-actions` aus `GET …/actions`. Aktionen mit Ziel oder Dialog (FORM_ACTIONS) sammeln den Grund im
 * eigenen Formular (`reason: false`), alle anderen mit Pflichtgrund in der Leiste.
 */
export function actionButtons(actions, locale = 'de-DE', own = {}) {
    // 1.39 (Admin-Design 7.38): „Weiter an …“ ist der eine Hauptknopf; eine Fachaktion mit `primary` steht dann daneben (sekundär)
    const hasForward = (actions || []).some((action) => action.key === 'forward');
    return (actions || []).map((action) => {
        const button = { key: action.key, reason: !FORM_ACTIONS.includes(action.key) && !!action.reasonRequired };
        if (action.key === 'forward') {
            const next = action.next || {};
            button.main = true;
            button.next = { label: labelOf(next.label, locale), final: !!next.final, stationIds: next.stationIds || [] };
            return button;
        }
        if (own[action.key]) {
            // eigene Ordo-Aktion ohne Standardschlüssel der Vorlage (z. B. `return` „Zurück auf den Weg“)
            Object.assign(button, { variant: 'secondary' }, own[action.key]);
        } else if (action.kind === 'specific') {
            button.label = labelOf(action.label, locale) || action.key;
            button.icon = action.icon || 'regular-checkmark';
            button.variant = action.primary ? 'primary' : 'secondary';
            // Hauptschritt der Station (z. B. „Bestand ok“) steht in der Aktionsleiste vorn (DESIGN.md 7.20, Welle 5)
            if (action.primary && !hasForward) {
                button.main = true;
            }
        }

        return button;
    });
}

/** Ab 1.52 (5.34, DESIGN.md 7.51) ersetzt „Verschieben“ diese Knöpfe; der Server liefert sie weiter für ältere Aufrufer. */
export const MOVE_REPLACED = ['back', 'move', 'skip'];

/** Schlüssel von „Zurück auf den Weg“ in der Leiste (Server-Schlüssel `return`, siehe `serverKey`). */
export const PATH_RETURN = 'path_return';

/** Schlüssel der Leiste → Schlüssel der Server-Aktion (`POST /position/{id}/action/{key}`). */
export function serverKey(key) {
    return key === PATH_RETURN ? 'return' : key;
}

/**
 * Knöpfe ab 1.52: ohne „Zurück“, „Verschieben“ (alt) und „Überspringen“ (ab 1.53.7 stehen sie im Werkzeugkasten: „Verschieben“,
 * „Zurückgeben“). „Umleiten“ (Wechsel intern ↔ Lieferant, `reroute`) bleibt nur,
 * wenn `reroute` Beschriftung und Icon mitgibt (Kundenservice, Chef), als Fachaktion `switch_supplier` im Menü „⋯“.
 */
export function moveButtons(buttons, { reroute = null } = {}) {
    return (buttons || [])
        .filter((button) => !MOVE_REPLACED.includes(button.key))
        .flatMap((button) => {
            if (button.key === 'return') {
                // „Zurück auf den Weg“ (Chef, Weg verlassen) ist kein „Zurückgeben“: eigener Schlüssel, damit der Werkzeugkasten
                // (DESIGN.md 7.53 blendet `return` im Menü „⋯“ aus) ihn nicht verschluckt; ausgeführt wird weiter `return`
                return [{ ...button, key: PATH_RETURN }];
            }
            if (button.key !== 'reroute') {
                return [button];
            }

            return reroute ? [{ ...button, key: 'switch_supplier', variant: 'secondary', reason: false, ...reroute }] : [];
        });
}

/**
 * „Lieferant wechseln“ (bisher „Umleiten“) nur für Kundenservice und Chef (Benutzer 25.12.): `ld_ordo.editor` zusammen mit
 * `ld_ordo.service`, oder `ld_ordo.chef`. Logistik hat `ld_ordo.editor`, aber nicht `ld_ordo.service`. Der Server prüft dasselbe.
 */
export function mayReroute(acl) {
    return !!acl && (acl.can('ld_ordo.chef') || (acl.can('ld_ordo.editor') && acl.can('ld_ordo.service')));
}

/**
 * 1.53.5 (Befund 25.12.): „Verschieben“ anbieten? Recht `ld_ordo.move` und `canMove` des Servers (Position liegt an einer Station
 * in einem eigenen Arbeitsplatz bzw. Chef). Fehlt `canMove` (älterer Server), zählt nur das Recht.
 */
export function mayMove(actions, acl) {
    return !!acl && acl.can('ld_ordo.move') && actions?.canMove !== false;
}

/**
 * Ist die Position fertig produziert (wie MoveRules::productionDone, Vertrag 1.53.6)? Stand `ready_to_ship` (auch angehalten von dort,
 * `heldFrom`), schon versendet bzw. zugestellt, oder alle Schritte im Abschnitt `production` erledigt bzw. übersprungen (mindestens einer).
 * Dann nimmt keine Produktions-Station sie mehr an; Ersatz gibt es über eine Reklamation mit „Neuproduktion anstoßen“.
 *
 * @param {object|null} position Entity (`stateMachineState.technicalName`, `heldFrom`) oder `{ state }`
 * @param {object|null} path Weg der Position aus `GET …/path` (`steps[]` mit `section`, `state`)
 */
export function productionDone(position, path) {
    let state = position?.stateMachineState?.technicalName || position?.state || null;
    if (state === 'on_hold') {
        state = position?.heldFrom || null;
    }
    if (state === 'cancelled') {
        return false;
    }
    if (['ready_to_ship', 'shipped', 'delivered'].includes(state)) {
        return true;
    }
    const steps = (path?.steps || []).filter((step) => step.section === 'production');

    return steps.length > 0 && steps.every((step) => ['done', 'skipped'].includes(step.state));
}

/** Aktion nach Schlüssel. */
export function findAction(actions, key) {
    return (actions || []).find((action) => action.key === key) || null;
}

/** Ziele einer Aktion als Auswahl `{ value, label }`. */
export function targetOptions(action, locale = 'de-DE') {
    return (action?.targets || []).map((target) => ({ value: target.key, label: labelOf(target.label, locale) }));
}

/** Kann das Formular abgeschickt werden? Grund Pflicht; bei Zurück/Verschieben auch ein Ziel. */
export function formReady(form) {
    if (!form || !String(form.reason || '').trim()) {
        return false;
    }

    return !['back', 'move'].includes(form.key) || !!form.target;
}

/** Protokolleinträge kürzen: neueste zuerst, höchstens `limit`. */
export function latest(entries, limit = 10) {
    return [...(entries || [])].sort((a, b) => String(b.at || '').localeCompare(String(a.at || ''))).slice(0, limit);
}

/** Darf der Wareneingang festgelegt werden? Nur Lieferanten-Positionen, die noch nicht eingegangen oder versendet sind. */
export function goodsInPossible(position) {
    if (!position || position.target !== 'supplier' || position.goodsIn?.receivedAt) {
        return false;
    }

    return !['shipped', 'delivered', 'cancelled'].includes(position.stateMachineState?.technicalName || position.state);
}

/**
 * Formular „Ware über uns“ fertig? Grund Pflicht; bei Weiterverarbeitung mindestens ein Prozess, sobald Opus Prozesse anbietet
 * (ohne Auswahl legt Opus nur die Verpackung an).
 */
export function goodsInReady(form, processCount = 0) {
    if (!form || !String(form.reason || '').trim() || !['production', 'shipping', 'none'].includes(form.next)) {
        return false;
    }

    return form.next !== 'production' || processCount === 0 || (form.processes || []).length > 0;
}
