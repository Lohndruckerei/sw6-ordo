import { apiClient } from '../../ld-admin-design/api';

/**
 * Admin-Routen der Stationen (Vertrag 1.21, admin-api.md 5.12) und ihrer Rechte (Vertrag 1.23, 5.14.5).
 * Header und Fehlertexte aus der Vorlage (DESIGN.md 7.26): `apiClient`, Fehlertext für den Benutzer `apiErrorText(error, fallback)`.
 */
const api = apiClient('/_action/ld-ordo');

export default {
    setup: () => api.get('/stations/setup'),
    mine: () => api.get('/stations/mine'),
    saveStation: (data) => api.post('/station', data),
    stationState: (id, action, count = null) => api.post(`/station/${id}/${action}`, { count }),
    deleteStation: (id) => api.delete(`/station/${id}`),
    saveWorkspace: (data) => api.post('/workspace', data),
    deleteWorkspace: (id) => api.delete(`/workspace/${id}`),
    saveRole: (data) => api.post('/role', data),
    applyRoles: (data) => api.post('/roles/apply', data),
};
