/** Admin-Routen der Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16). Fehlertext des Servers: `errorText(e)` aus station-api. */
const http = () => Shopware.Application.getContainer('init').httpClient;
const headers = (params) => ({ headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` }, ...(params ? { params } : {}) });

export default {
    contact: (orderId, lineItemId = null) => http()
        .get(`/_action/ld-ordo/order/${orderId}/contact`, headers(lineItemId ? { lineItemId } : null)).then((response) => response.data),
    contactLog: (orderId, data) => http().post(`/_action/ld-ordo/order/${orderId}/contact-log`, data, headers()),
    statistics: (kind, params) => http().get(`/_action/ld-ordo/statistics/${kind}`, headers(params)).then((response) => response.data),
    costing: (params) => http().get('/_action/ld-ordo/costing', headers(params)).then((response) => response.data),
    orderCosting: (ordoOrderId) => http().get(`/_action/ld-ordo/order/${ordoOrderId}/costing`, headers()).then((response) => response.data),
};

/** `mailto:` wie der Server (ContactRules::mailto): mit Text nur, solange die Adresse unter `max` Zeichen bleibt. */
export function mailtoUrl(email, subject, body = null, max = 1800) {
    const base = `mailto:${email}?subject=${encodeURIComponent(subject)}`;
    if (!body) {
        return base;
    }
    const full = `${base}&body=${encodeURIComponent(String(body).replace(/\r?\n/g, '\r\n'))}`;

    return full.length <= max ? full : base;
}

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
