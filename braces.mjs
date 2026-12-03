import { readFileSync } from 'node:fs';

const lines = readFileSync(process.argv[2], 'utf8').split(/\r?\n/);
let depth = 0;
let inBlockComment = false;

lines.forEach((line, index) => {
    let cleaned = line
        .replace(/'(?:[^'\\]|\\.)*'/g, "''")
        .replace(/"(?:[^"\\]|\\.)*"/g, '""')
        .replace(/`(?:[^`\\]|\\.)*`/g, '``');

    if (inBlockComment) {
        if (cleaned.includes('*/')) inBlockComment = false;
        return;
    }

    if (cleaned.includes('/*') && !cleaned.includes('*/')) {
        inBlockComment = true;
        return;
    }

    const trimmed = cleaned.trim();

    if (trimmed.startsWith('//') || trimmed.startsWith('*')) return;

    cleaned = cleaned.replace(/\/\/.*$/, '');

    for (const char of cleaned) {
        if (char === '{') depth += 1;
        if (char === '}') depth -= 1;
    }

    console.log(`${index + 1}\t${depth}\t${line.slice(0, 70)}`);
});

console.log('final depth', depth);
