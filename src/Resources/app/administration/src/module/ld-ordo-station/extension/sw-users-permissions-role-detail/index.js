/**
 * Shopware-Rolle: Karte „Ordo“ über den Reitern (Vertrag 1.23, admin-api.md 5.14.7), nur mit `ld_ordo.setup` (Übergang `ld_ordo.admin`).
 */
Shopware.Component.override('sw-users-permissions-role-detail', {
    template: `{% block sw_users_permissions_role_detail_content_card_view_tabs %}
<lo-role-card v-if="loMaySetup && $route.params.id" :role-id="$route.params.id" />
{% parent %}
{% endblock %}`,

    computed: {
        loMaySetup() {
            const acl = Shopware.Service('acl');

            return !!(acl?.can('ld_ordo.setup') || acl?.can('ld_ordo.admin'));
        },
    },
});
