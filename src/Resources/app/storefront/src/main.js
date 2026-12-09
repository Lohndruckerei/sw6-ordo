// Ordo-Frontend: Reklamationen im Kundenkonto (5.7.13), Knopf „Angebot als PDF“ im Warenkorb und Konfigurator (5.9.2)
import LdOrdoComplaintUploadPlugin from './plugin/ld-ordo-complaint-upload.plugin';
import LdOrdoComplaintFormPlugin from './plugin/ld-ordo-complaint-form.plugin';
import LdOrdoOfferPlugin from './plugin/ld-ordo-offer.plugin';

const PluginManager = window.PluginManager;
PluginManager.register('LdOrdoComplaintUpload', LdOrdoComplaintUploadPlugin, '[data-ld-ordo-complaint-upload]');
PluginManager.register('LdOrdoComplaintForm', LdOrdoComplaintFormPlugin, '[data-ld-ordo-complaint-form]');
PluginManager.register('LdOrdoOffer', LdOrdoOfferPlugin, '[data-ld-ordo-offer]');
