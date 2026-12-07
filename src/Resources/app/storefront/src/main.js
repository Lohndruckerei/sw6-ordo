// Ordo-Frontend: Reklamationen im Kundenkonto (5.7.13)
import LdOrdoComplaintUploadPlugin from './plugin/ld-ordo-complaint-upload.plugin';
import LdOrdoComplaintFormPlugin from './plugin/ld-ordo-complaint-form.plugin';

const PluginManager = window.PluginManager;
PluginManager.register('LdOrdoComplaintUpload', LdOrdoComplaintUploadPlugin, '[data-ld-ordo-complaint-upload]');
PluginManager.register('LdOrdoComplaintForm', LdOrdoComplaintFormPlugin, '[data-ld-ordo-complaint-form]');
