/**
 * Validates every single file component: parses it, compiles the template and
 * the <script setup> block and reports any error or warning.
 *
 * Usage: node validate-sfc.mjs
 */
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join, extname } from 'node:path';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';

const ROOT = fileURLToPath(new URL('./resources/js/', import.meta.url));

function collect(directory, files = []) {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const fullPath = join(directory, entry.name);

        if (entry.isDirectory()) {
            collect(fullPath, files);
            continue;
        }

        if (extname(entry.name) === '.vue') {
            files.push(fullPath);
        }
    }

    return files;
}

let failures = 0;

for (const file of collect(ROOT)) {
    const source = readFileSync(file, 'utf8');
    const { descriptor, errors } = parse(source, { filename: file });
    const messages = errors.map((error) => `parse: ${error.message}`);

    if (descriptor.template) {
        const result = compileTemplate({
            id: 'validate',
            filename: file,
            source: descriptor.template.content,
            compilerOptions: { expressionPlugins: ['typescript'] },
        });

        messages.push(...result.errors.map((error) => `template: ${error.message ?? error}`));
    }

    if (descriptor.scriptSetup || descriptor.script) {
        try {
            compileScript(descriptor, { id: 'validate' });
        } catch (error) {
            messages.push(`script: ${error.message}`);
        }
    }

    if (messages.length > 0) {
        failures += 1;
        console.log(`\n${file.replace(ROOT, '')}`);

        for (const message of messages) {
            console.log(`  ${message}`);
        }
    }
}

console.log(`\n${failures} file(s) with errors.`);
