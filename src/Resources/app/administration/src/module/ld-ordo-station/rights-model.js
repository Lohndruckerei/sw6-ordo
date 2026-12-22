/**
 * Alltagsrechte aus Arbeitsplätzen im Browser (Vertrag 1.23, admin-api.md 5.14), ohne Shopware-Abhängigkeit (testbar mit node):
 * - `stationKeys()`: alle Rollenschlüssel, die die Stationen mitbringen (für die Auflösung);
 * - `buildExpansion()`: Schlüssel → Entity-Rechte über Shopwares `privileges.getPrivilegesForAdminPrivilegeKeys` (wie der Rolleneditor);
 * - `levelsOf()`: Zusatzstufen der Stationen eines Arbeitsplatzes (z. B. Proba „Übergeben an die Produktion“);
 * - `groupKeys()`: Schlüssel nach Plugin gruppiert mit lesbaren Namen („diese Rolle bekommt dadurch: …“).
 */

/** @returns {string[]} sortierte Rollenschlüssel (`plugin.rolle`) aus view/edit/levels aller Stationen, dazu die Grundrechte */
export function stationKeys(stations) {
    // Grundrechte wie RightsRules::BASE_KEYS (ab 1.28 auch order.viewer: die Akte ist die Shopware-Bestellansicht)
    const keys = new Set(['ld_ordo.viewer', 'order.viewer']);
    (stations || []).forEach((station) => {
        const privileges = station.privileges || {};
        [...(privileges.view || []), ...(privileges.edit || []), ...(privileges.levels || []).flatMap((level) => level.privileges || [])]
            .filter((key) => /^[a-z0-9_]+\.[a-z0-9_]+$/.test(key))
            .forEach((key) => keys.add(key));
    });

    return [...keys].sort();
}

/**
 * @param {{ getPrivilegesForAdminPrivilegeKeys: function(string[]): string[], getRequiredPrivileges?: function(): string[] }} service
 * @returns {{ expansion: Object<string, string[]>, required: string[] }}
 */
export function buildExpansion(service, keys) {
    const expansion = {};
    // F3-Nachtrag (1.46.1, 5.29.3): jeder `*.setup_view`, den ein installiertes Plugin anbietet, kommt mit; der Server liest die
    // angebotenen Schlüssel aus `expansion` und gibt sie jeder Rolle mit Arbeitsplatz
    [...keys, ...offeredSetupView(service)].forEach((key) => {
        expansion[key] = (service.getPrivilegesForAdminPrivilegeKeys([key]) || []).filter((privilege) => privilege !== key);
    });

    return { expansion, required: [...(service.getRequiredPrivileges?.() || [])] };
}

/** @returns {string[]} sortierte `*.setup_view`-Schlüssel aus Shopwares Rechte-Zuordnungen (`getPrivilegesMappings`) */
export function offeredSetupView(service) {
    const keys = new Set();
    (service.getPrivilegesMappings?.() || []).forEach((mapping) => {
        if (mapping?.key && mapping.roles && Object.prototype.hasOwnProperty.call(mapping.roles, 'setup_view')) {
            keys.add(`${mapping.key}.setup_view`);
        }
    });

    return [...keys].filter((key) => /^[a-z0-9_]+\.setup_view$/.test(key)).sort();
}

/** @returns {{ key: string, label: *, stations: string[] }[]} Zusatzstufen der Stationen eines Arbeitsplatzes (erste Meldung je Schlüssel) */
export function levelsOf(stations, stationIds) {
    const result = new Map();
    (stationIds || []).forEach((id) => {
        const station = (stations || []).find((item) => item.id === id);
        (station?.privileges?.levels || []).forEach((level) => {
            if (!result.has(level.key)) {
                result.set(level.key, { key: level.key, label: level.label, stations: [] });
            }
            result.get(level.key).stations.push(station.name);
        });
    });

    return [...result.values()];
}

/**
 * Lesbarer Name eines Schlüssels aus den Rechte-Snippets von Shopware und den Plugins (`sw-privileges.*`).
 * @param {function(string): boolean} has  Snippet vorhanden?
 * @param {function(string): string} text  Snippet lesen
 */
export function keyLabel(key, has, text) {
    if (key.includes(':')) {
        return key;
    }
    const [plugin, role] = key.split('.');
    const additional = `sw-privileges.additional_permissions.${plugin}.${role}`;
    if (has(additional)) {
        return text(additional);
    }
    const base = `sw-privileges.permissions.${plugin}.label`;
    const roleKey = `sw-privileges.roles.${role}`;
    if (has(base)) {
        return `${text(base)}: ${has(roleKey) ? text(roleKey) : role}`;
    }

    return key;
}

/**
 * Schlüssel nach Plugin gruppiert (Reihenfolge wie gemeldet), Entity-Rechte unter „weitere“.
 * @returns {{ plugin: string, items: { key: string, label: string }[] }[]}
 */
export function groupKeys(keys, label) {
    const groups = new Map();
    (keys || []).forEach((key) => {
        const plugin = key.includes(':') ? 'other' : key.split('.')[0].replace(/^ld_/, '');
        if (!groups.has(plugin)) {
            groups.set(plugin, { plugin, items: [] });
        }
        groups.get(plugin).items.push({ key, label: label(key) });
    });

    return [...groups.values()];
}

/** Rolle braucht Übernahme? verwaltet und nicht im Gleichstand (Server `inSync`). */
export function needsApply(roles) {
    return (roles || []).some((role) => role.managed && !role.inSync);
}
