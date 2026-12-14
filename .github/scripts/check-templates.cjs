// Prüft alle Inline-Vorlagen (`template: \`…\``) der Administration mit dem Vue-Compiler, z. B. v-else ohne v-if davor.
// Ein solcher Fehler fällt sonst erst zur Laufzeit auf (Komponente fehlt, nur „compiler-30“ in der Konsole).
// Aufruf: node .github/scripts/check-templates.cjs [Pfad zu @vue/compiler-dom]
const fs = require('fs');
const path = require('path');

const candidates = [
    process.argv[2],
    process.env.VUE_COMPILER_DOM,
    '/var/www/html/vendor/shopware/administration/Resources/app/administration/node_modules/@vue/compiler-dom',
    '@vue/compiler-dom',
].filter(Boolean);
let compiler = null;
for (const candidate of candidates) {
    try {
        compiler = require(candidate);
        break;
    } catch (e) { /* nächsten Pfad versuchen */ }
}
if (!compiler) {
    console.log('Hinweis: @vue/compiler-dom nicht gefunden, Vorlagen ungeprüft (Pfad als Argument oder VUE_COMPILER_DOM).');
    process.exit(0);
}

const root = path.join(__dirname, '../../src/Resources/app/administration/src');
let count = 0;
let bad = 0;
(function walk(dir) {
    for (const name of fs.readdirSync(dir)) {
        const file = path.join(dir, name);
        if (fs.statSync(file).isDirectory()) {
            if (name !== 'node_modules') walk(file);
            continue;
        }
        if (!file.endsWith('.js')) continue;
        const source = fs.readFileSync(file, 'utf8');
        const re = /template:\s*`([\s\S]*?)`\s*,/g;
        let match;
        while ((match = re.exec(source))) {
            if (match[1].includes('${')) continue;
            count++;
            const errors = [];
            compiler.compile(match[1], { onError: (e) => errors.push(`${e.message} (Zeile ${e.loc ? e.loc.start.line : '?'} der Vorlage)`), onWarn: () => {} });
            if (errors.length) {
                bad++;
                console.log(`${path.relative(root, file)}: ${errors.join('; ')}`);
            }
        }
    }
})(root);
if (bad) {
    console.log(`${bad} von ${count} Vorlagen fehlerhaft`);
    process.exit(1);
}
console.log(`${count} Vorlagen kompilieren`);
