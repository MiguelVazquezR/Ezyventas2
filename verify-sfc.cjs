const fs = require('fs');
const path = require('path');

const compiler = require('vue/compiler-sfc');
const esbuild = require('esbuild');

// Compiles the script and template of every SFC passed in the CLI (or the
// default catalog) so broken markup or syntax never reaches `vite build`.
const defaultFiles = [
    'resources/js/Pages/Service/Create.vue',
    'resources/js/Pages/Service/Edit.vue',
    'resources/js/Pages/Service/Partials/ServiceForm.vue',
    'resources/js/Pages/ServiceOrder/Create.vue',
    'resources/js/Pages/ServiceOrder/Edit.vue',
    'resources/js/Pages/ServiceOrder/Partials/Form/MainInformation.vue',
    'resources/js/Pages/ServiceOrder/Partials/Form/OrderItems.vue',
    'resources/js/Pages/ServiceOrder/Partials/Form/AdditionalDetails.vue',
    'resources/js/Pages/Promotion/Create.vue',
    'resources/js/Pages/Quote/Create.vue',
    'resources/js/Pages/Quote/Edit.vue',
];

const files = process.argv.slice(2).length ? process.argv.slice(2) : defaultFiles;

let failed = false;

for (const relative of files) {
    const filename = path.resolve(relative);
    const source = fs.readFileSync(filename, 'utf8');

    if (source.includes('<!--CHUNK-->')) {
        failed = true;
        console.log(`[CHUNK LEFTOVER] ${relative}`);
    }

    const { descriptor, errors } = compiler.parse(source, { filename });

    if (errors.length) {
        failed = true;
        console.log(`[PARSE FAIL] ${relative}`);
        errors.forEach(error => console.log(`  - ${error.message}`));
        continue;
    }

    const script = descriptor.scriptSetup || descriptor.script;

    if (script) {
        try {
            esbuild.transformSync(script.content, { loader: 'js', sourcefile: `${relative}#script` });
        } catch (error) {
            failed = true;
            console.log(`[SCRIPT FAIL] ${relative}`);
            console.log(`  - ${String(error.message).split('\n').slice(0, 4).join('\n    ')}`);
        }
    }

    if (descriptor.template) {
        const templateResult = compiler.compileTemplate({
            source: descriptor.template.content,
            filename,
            id: relative,
        });

        if (templateResult.errors.length) {
            failed = true;
            console.log(`[TEMPLATE FAIL] ${relative}`);
            templateResult.errors.forEach(error => console.log(`  - ${error.message ?? error}`));
            continue;
        }
    }

    console.log(`[OK] ${relative}`);
}

console.log(failed ? 'RESULT: FAIL' : 'RESULT: PASS');
