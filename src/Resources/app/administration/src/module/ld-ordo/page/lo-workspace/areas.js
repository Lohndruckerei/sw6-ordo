/**
 * Bereiche des Ordo-Arbeitsplatzes, die ein Fach-Arbeitsplatz ersetzt (Bedienung Runde 2, A1; Vertrag 1.20, 5.11.3).
 * Ohne Shopware-Abhängigkeit (tests/Arbeitsplatz/areas.test.mjs).
 *
 * Ist der Fach-Arbeitsplatz im gemeinsamen Register (`workspaces()` aus ld-admin-design/workspace.js) angemeldet, blendet
 * Ordo den Bereich aus; fehlt das Plugin, erscheint er wieder (allein lauffähig). Erkannt am Rechte-Präfix.
 */
export const REPLACED_BY = {
    artwork: 'ld_proba.',
    production: 'ld_opus.',
    shipping: 'ld_vectura.',
};

/** Bereiche, die wegen eines registrierten Fach-Arbeitsplatzes entfallen. `registry` = window.ldAdminWorkspaces oder null. */
export function replacedAreas(registry) {
    const prefixes = (registry?.workspaces || []).map((workspace) => workspace.privilegePrefix);

    return Object.keys(REPLACED_BY).filter((area) => prefixes.includes(REPLACED_BY[area]));
}

/** `names` ohne die ersetzten Bereiche, Reihenfolge bleibt. */
export function visibleAreas(names, registry) {
    const hidden = replacedAreas(registry);

    return names.filter((name) => !hidden.includes(name));
}
