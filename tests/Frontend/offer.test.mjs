// Knopf „Angebot als PDF“ (Vertrag 5.9.2): Body, PDF-Link, Fehler- und Erfolgsmeldungen.
// Aufruf (check-all.sh): node --no-warnings --test tests/Frontend/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    buildBody, createConfigurationStore, errorMessage, format, isEmailError, pdfUrl, resultText,
} from '../../src/Resources/app/storefront/src/plugin/ld-ordo-offer.helpers.js';

const texts = {
    success: 'Ihr Angebot %number% ist unterwegs an %email%.',
    notSent: 'Ihr Angebot %number% ist erstellt, die E-Mail konnte aber gerade nicht versendet werden.',
};
const code = '0123456789abcdef0123456789abcdef';
const template = '/ld-ordo/offer/00000000000000000000000000000000/pdf';
const error = (status, detail, details = []) => ({
    errors: [{ status: String(status), code: 'LD_ORDO__OFFER_INVALID', detail, meta: details.length ? { details } : {} }],
});

test('Warenkorb: Kunde ohne Mail, Gast mit getrimmter Mail', () => {
    assert.deepEqual(buildBody({ source: 'cart', guest: false, email: 'x@y.de' }), { source: 'cart' });
    assert.deepEqual(buildBody({ source: 'cart', guest: true, email: '  gast@beispiel.de ' }), { source: 'cart', email: 'gast@beispiel.de' });
    assert.deepEqual(buildBody({ source: 'unbekannt' }), { source: 'cart' });
});

test('Konfigurator: ohne Konfiguration kein Body, sonst Konfiguration wie cart/add', () => {
    assert.equal(buildBody({ source: 'configuration', configuration: null }), null);
    const configuration = { productId: 'abc', width: 500, height: 300 };
    assert.deepEqual(buildBody({ source: 'configuration', configuration, guest: true, email: 'a@b.de' }), {
        source: 'configuration', configuration, email: 'a@b.de',
    });
});

test('PDF-Link auf der eigenen Domain aus dem deepLink-Code', () => {
    assert.equal(pdfUrl(template, `https://shop.example/ld-ordo/offer/${code}`), `/ld-ordo/offer/${code}/pdf`);
    assert.equal(pdfUrl(template, `http://ld-dev.lan/ld-ordo/offer/${code.toUpperCase()}`), `/ld-ordo/offer/${code}/pdf`);
    assert.equal(pdfUrl(template, ''), null);
    assert.equal(pdfUrl(template, 'https://shop.example/ld-ordo/offer/kurz'), null);
    assert.equal(pdfUrl('', `/ld-ordo/offer/${code}`), null);
});

test('Fehlermeldung des Kerns, sonst Rückfalltext', () => {
    assert.equal(errorMessage(error(429, 'Sie haben in der letzten Stunde schon 10 Angebote angefordert.'), 'Rückfall'), 'Sie haben in der letzten Stunde schon 10 Angebote angefordert.');
    assert.equal(errorMessage(null, 'Rückfall'), 'Rückfall');
    assert.equal(errorMessage({ errors: [] }, 'Rückfall'), 'Rückfall');
    assert.equal(errorMessage({ errors: [{ detail: ' ' }] }, 'Rückfall'), 'Rückfall');
});

test('Mail-Fehler nur bei Gästen und 400 ohne Details am Feld', () => {
    assert.equal(isEmailError(400, error(400, 'Die E-Mail-Adresse ist nicht gültig.'), true), true);
    assert.equal(isEmailError(400, error(400, 'The email address is not valid.'), true), true);
    assert.equal(isEmailError(400, error(400, 'Die E-Mail-Adresse ist nicht gültig.'), false), false);
    assert.equal(isEmailError(400, error(400, 'Der Warenkorb ist leer – für ein Angebot bitte zuerst Artikel hinzufügen.'), true), false);
    assert.equal(isEmailError(400, error(400, 'Konfiguration ungültig (E-Mail)', [{ code: 'x', message: 'y' }]), true), false);
    assert.equal(isEmailError(429, error(429, 'E-Mail zu oft'), true), false);
});

test('Rückmeldung: unterwegs oder erstellt ohne Mail', () => {
    assert.equal(resultText({ number: 'AN-1001', email: 'a@b.de', sent: true }, texts), 'Ihr Angebot AN-1001 ist unterwegs an a@b.de.');
    assert.equal(resultText({ number: 'AN-1002', email: 'a@b.de', sent: false }, texts), 'Ihr Angebot AN-1002 ist erstellt, die E-Mail konnte aber gerade nicht versendet werden.');
    assert.equal(format('%a% und %b%', { a: 1 }), '1 und %b%');
});

test('Konfiguration je Produkt merken, auch vor dem Start des Knopfs', () => {
    const store = createConfigurationStore();
    assert.equal(store.get('ABC'), null);
    store.remember({ productId: 'ABC', configuration: { width: 1 } });
    store.remember({ productId: 'abc', configuration: null });
    store.remember(null);
    assert.deepEqual(store.get('abc'), { width: 1 });
    store.remember({ productId: 'abc', configuration: { width: 2 } });
    assert.deepEqual(store.get('ABC'), { width: 2 });
    assert.equal(store.get(null), null);
});
