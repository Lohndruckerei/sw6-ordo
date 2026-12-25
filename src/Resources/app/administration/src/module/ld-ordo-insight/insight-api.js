import { apiClient } from '../../ld-admin-design/api';

/** Admin-Routen der Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16). Header aus der Vorlage (7.26); Fehlertext `apiErrorText`. */
const api = apiClient('/_action/ld-ordo');

export default {
    contact: (orderId, lineItemId = null) => api.get(`/order/${orderId}/contact`, { params: lineItemId ? { lineItemId } : undefined }),
    contactLog: (orderId, data) => api.post(`/order/${orderId}/contact-log`, data),
    // Stufe 6 (Vertrag 1.26, 5.17.3)
    contactFor: (context, id) => api.get(`/contact/${context}/${id}`),
    contactLogFor: (data) => api.post('/contact-log', data),
    textTemplates: (context = null) => api.get('/text-templates', { params: context ? { context } : undefined }).then((data) => data.templates || []),
    saveTextTemplate: (data) => api.post('/text-template', data),
    deleteTextTemplate: (id) => api.delete(`/text-template/${id}`),
    previewTextTemplate: (data) => api.post('/text-template/preview', data),
    statistics: (kind, params) => api.get(`/statistics/${kind}`, { params }),
    // E-4a (Vertrag 1.50, 5.33): Widersprüche jetzt prüfen (Chef); lesen über statistics('contradictions')
    runContradictions: () => api.post('/statistics/contradictions/run', {}),
    costing: (params) => api.get('/costing', { params }),
    orderCosting: (ordoOrderId) => api.get(`/order/${ordoOrderId}/costing`),
    // Startseite aus Widgets (Vertrag 1.32, 5.20)
    widgets: (workspaceId = null) => api.get('/widgets', { params: workspaceId ? { workspaceId } : undefined }),
    widgetCatalog: (workspaceId = null) => api.get('/widgets/catalog', { params: workspaceId ? { workspaceId } : undefined }),
    // „Boxen verschieben“: `arrangement` (grouped|free) wird mit dem Layout bzw. der Vorlage gespeichert
    saveWidgetLayout: (workspaceId, widgets, arrangement = undefined) => api.post('/widgets/layout', { workspaceId, widgets, arrangement }),
    resetWidgetLayout: (workspaceId = null) => api.delete('/widgets/layout', { params: workspaceId ? { workspaceId } : undefined }),
    saveWidgetTemplate: (workspaceId, widgets, arrangement = undefined) => api.post('/widgets/template', { workspaceId, widgets, arrangement }),
    resetWidgetTemplate: (workspaceId = null) => api.delete('/widgets/template', { params: workspaceId ? { workspaceId } : undefined }),
};

/** Öffnet `mailto:`/`tel:` beim Standardprogramm (Outlook, Starface), ohne die Seite zu verlassen. */
export function openExternal(url) {
    const link = document.createElement('a');
    link.href = url;
    link.rel = 'noopener';
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
}
