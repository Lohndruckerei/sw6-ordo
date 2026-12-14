/** Admin-Routen der Stationen Stufe 6 „Kundenservice“ (Vertrag 1.26, admin-api.md 5.17). Fehlertext: `errorText(e)` aus station-api. */
const http = () => Shopware.Application.getContainer('init').httpClient;
const headers = (params) => ({ headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` }, ...(params ? { params } : {}) });
const data = (response) => response.data;

export default {
    // Angebote (5.17.2)
    offers: (params) => http().get('/_action/ld-ordo/offers', headers(params)).then(data),
    offer: (id) => http().get(`/_action/ld-ordo/offer/${id}`, headers()).then(data),
    closeOffer: (id, body) => http().post(`/_action/ld-ordo/offer/${id}/close`, body, headers()).then(data),
    reopenOffer: (id, body = {}) => http().post(`/_action/ld-ordo/offer/${id}/reopen`, body, headers()).then(data),
    resendOffer: (id, body = {}) => http().post(`/_action/ld-ordo/offer/${id}/resend`, body, headers()).then(data),
    offerPdf: (id) => http().get(`/_action/ld-ordo/offer/${id}/pdf`, { ...headers(), responseType: 'blob' }).then(data),
    orderOffers: (ordoOrderId) => http().get(`/_action/ld-ordo/order/${ordoOrderId}/offers`, headers()).then((response) => response.data.offers || []),
    followUp: (body) => http().post('/_action/ld-ordo/follow-up', body, headers()).then(data),
    // Textbausteine (5.17.3)
    textTemplates: (context = null) => http().get('/_action/ld-ordo/text-templates', headers(context ? { context } : null)).then((response) => response.data.templates || []),
    saveTextTemplate: (body) => http().post('/_action/ld-ordo/text-template', body, headers()).then(data),
    deleteTextTemplate: (id) => http().delete(`/_action/ld-ordo/text-template/${id}`, headers()),
    previewTextTemplate: (body) => http().post('/_action/ld-ordo/text-template/preview', body, headers()).then(data),
    // Kundenanfragen (5.17.6)
    inquiries: (params) => http().get('/_action/ld-ordo/inquiries', headers(params)).then(data),
    inquiry: (id) => http().get(`/_action/ld-ordo/inquiry/${id}`, headers()).then(data),
    createInquiry: (body) => http().post('/_action/ld-ordo/inquiry', body, headers()).then(data),
    inquiryState: (id, body) => http().post(`/_action/ld-ordo/inquiry/${id}/state`, body, headers()).then(data),
    inquiryReturn: (id, body) => http().post(`/_action/ld-ordo/inquiry/${id}/return`, body, headers()).then(data),
    // Retouren (5.17.5)
    returns: (params) => http().get('/_action/ld-ordo/returns', headers(params)).then(data),
    returnDetail: (id) => http().get(`/_action/ld-ordo/return/${id}`, headers()).then(data),
    orderReturns: (ordoOrderId) => http().get(`/_action/ld-ordo/order/${ordoOrderId}/returns`, headers()).then((response) => response.data.returns || []),
    returnOptions: (orderId) => http().get(`/_action/ld-ordo/return-options/${orderId}`, headers()).then((response) => response.data.positions || []),
    createReturn: (body) => http().post('/_action/ld-ordo/return', body, headers()).then(data),
    returnAction: (id, action, body = {}) => http().post(`/_action/ld-ordo/return/${id}/${action}`, body, headers()).then(data),
    returnLabelUpload: (id, form) => http().post(`/_action/ld-ordo/return/${id}/label-upload`, form, headers()).then(data),
};

/** Datei aus einem Blob herunterladen (PDF). */
export function download(blob, filename) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Datum „31.12.2026“ bzw. „31/12/2026“ aus `YYYY-MM-DD` oder ISO-Zeit. */
export function day(value, locale = 'de-DE') {
    if (!value) {
        return '–';
    }
    const date = new Date(String(value).length === 10 ? `${value}T12:00:00` : value);

    return Number.isNaN(date.getTime()) ? '–' : date.toLocaleDateString(locale, { day: '2-digit', month: '2-digit', year: 'numeric' });
}

/** Ist eine Wiedervorlage fällig (Zeitpunkt erreicht)? */
export function isDue(value, now = new Date()) {
    return !!value && new Date(value).getTime() <= now.getTime();
}
