/* GENERIERT aus ld-admin-design 1.8.4 (89ec665) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Reiter mit Icon, Zähler und Warnhinweis; bricht auf schmalen Bildschirmen um statt überzulaufen.
 * Ab etwa 7 gleichartigen Einträgen stattdessen den Wechsler `lo-picker` (DESIGN.md 7.14).
 *
 * items: [{ name, label, icon, count?, urgent?, urgentLabel?, warn?, warnText? }]
 * `urgent`: zweite Zahl hinter dem Zähler („12 · 3 dringend“), nur wenn > 0; immer mit Wort, nie nur Farbe.
 */
export default {
    template: `
<nav
    class="lo-tabs"
    :aria-label="ariaLabel"
>
    <button
        v-for="item in items"
        :key="item.name"
        type="button"
        class="lo-tabs__item"
        :class="{ 'is--active': item.name === active, 'is--warn': item.warn }"
        :aria-current="item.name === active ? 'page' : undefined"
        @click="$emit('select', item.name)"
    >
        <mt-icon
            class="lo-tabs__icon"
            :name="item.icon"
            size="16px"
        />
        <span class="lo-tabs__label">{{ item.label }}</span>
        <span
            v-if="item.count !== undefined && item.count !== null"
            class="lo-tabs__count"
        >
            {{ item.count }}
        </span>
        <span
            v-if="item.urgent"
            class="lo-tabs__urgent"
        >
            · {{ item.urgent }} {{ item.urgentLabel || $tc('lo-design.tabs.urgent') }}
        </span>
        <mt-icon
            v-if="item.warn"
            v-tooltip="item.warnText || ''"
            class="lo-tabs__warn"
            name="regular-exclamation-triangle"
            size="12px"
        />
    </button>
</nav>`,

    emits: ['select'],

    props: {
        items: {
            type: Array,
            required: true,
        },

        active: {
            type: String,
            required: true,
        },

        ariaLabel: {
            type: String,
            required: false,
            default: null,
        },
    },
};
