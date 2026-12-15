import { apiClient } from '../../ld-admin-design/api';
import { formatDate } from '../../ld-admin-design/format';

/** Admin-Routen der Stationen Stufe 6 „Kundenservice“ (Vertrag 1.26, admin-api.md 5.17). Header aus der Vorlage (7.26); Fehlertext `apiErrorText`. */
const api = apiClient('/_action/ld-ordo');

export default {
    // Angebote (5.17.2)
    offers: (params) => api.get('/offers', { params: params }),
    offer: (id) => api.get(`/offer/${id}`),
    closeOffer: (id, body) => api.post(`/offer/${id}/close`, body),
    reopenOffer: (id, body = {}) => api.post(`/offer/${id}/reopen`, body),
    resendOffer: (id, body = {}) => api.post(`/offer/${id}/resend`, body),
    offerPdf: (id) => api.get(`/offer/${id}/pdf`, { responseType: 'blob' }),
    orderOffers: (ordoOrderId) => api.get(`/order/${ordoOrderId}/offers`).then((data) => data.offers || []),
    followUp: (body) => api.post('/follow-up', body),
    // Textbausteine (5.17.3)
    textTemplates: (context = null) => api.get('/text-templates', { params: context ? { context } : undefined }).then((data) => data.templates || []),
    saveTextTemplate: (body) => api.post('/text-template', body),
    deleteTextTemplate: (id) => api.delete(`/text-template/${id}`),
    previewTextTemplate: (body) => api.post('/text-template/preview', body),
    // Kundenanfragen (5.17.6)
    inquiries: (params) => api.get('/inquiries', { params: params }),
    inquiry: (id) => api.get(`/inquiry/${id}`),
    createInquiry: (body) => api.post('/inquiry', body),
    inquiryState: (id, body) => api.post(`/inquiry/${id}/state`, body),
    inquiryReturn: (id, body) => api.post(`/inquiry/${id}/return`, body),
    // Retouren (5.17.5)
    returns: (params) => api.get('/returns', { params: params }),
    returnDetail: (id) => api.get(`/return/${id}`),
    orderReturns: (ordoOrderId) => api.get(`/order/${ordoOrderId}/returns`).then((data) => data.returns || []),
    returnOptions: (orderId) => api.get(`/return-options/${orderId}`).then((data) => data.positions || []),
    createReturn: (body) => api.post('/return', body),
    returnAction: (id, action, body = {}) => api.post(`/return/${id}/${action}`, body),
    returnLabelUpload: (id, form) => api.post(`/return/${id}/label-upload`, form, { headers: { 'Content-Type': 'multipart/form-data' } }),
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

/** Datum „31.12.2026“ aus `YYYY-MM-DD` (Kalendertag, nicht umgerechnet) oder ISO-Zeit (Zeitzone des Benutzers), Vorlage `formatDate`. */
export function day(value) {
    return formatDate(value);
}

/** Ist eine Wiedervorlage fällig (Zeitpunkt erreicht)? */
export function isDue(value, now = new Date()) {
    return !!value && new Date(value).getTime() <= now.getTime();
}
