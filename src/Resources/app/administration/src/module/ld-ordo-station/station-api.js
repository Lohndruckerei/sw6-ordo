/** Admin-Routen der Stationen (Vertrag 1.21, admin-api.md 5.12) und ihrer Rechte (Vertrag 1.23, 5.14.5). Fehlertext des Servers für den Benutzer: `errorText(e)`. */
const http = () => Shopware.Application.getContainer('init').httpClient;
const headers = () => ({ headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` } });

export default {
    setup: () => http().get('/_action/ld-ordo/stations/setup', headers()).then((response) => response.data),
    mine: () => http().get('/_action/ld-ordo/stations/mine', headers()).then((response) => response.data),
    saveStation: (data) => http().post('/_action/ld-ordo/station', data, headers()).then((response) => response.data),
    stationState: (id, action, count = null) => http().post(`/_action/ld-ordo/station/${id}/${action}`, { count }, headers()),
    deleteStation: (id) => http().delete(`/_action/ld-ordo/station/${id}`, headers()),
    saveWorkspace: (data) => http().post('/_action/ld-ordo/workspace', data, headers()).then((response) => response.data),
    deleteWorkspace: (id) => http().delete(`/_action/ld-ordo/workspace/${id}`, headers()),
    saveRole: (data) => http().post('/_action/ld-ordo/role', data, headers()).then((response) => response.data),
    applyRoles: (data) => http().post('/_action/ld-ordo/roles/apply', data, headers()).then((response) => response.data),
};

export function errorText(error, fallback) {
    return error?.response?.data?.errors?.[0]?.detail || fallback;
}
