import assert from 'node:assert/strict';
import { Buffer } from 'node:buffer';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import ts from 'typescript';

const source = await readFile(
    new URL('../../resources/js/lib/siga-display.ts', import.meta.url),
    'utf8',
);
const { outputText } = ts.transpileModule(source, {
    compilerOptions: {
        module: ts.ModuleKind.ESNext,
        target: ts.ScriptTarget.ES2022,
    },
});
const { formatSigaText, formatSigaIdentifier } = await import(
    `data:text/javascript;base64,${Buffer.from(outputText).toString('base64')}`
);

test('formats institutional names and positions without altering codes or established casing', () => {
    assert.equal(
        formatSigaText('DIRECCIÓN DE TALENTO HUMANO'),
        'Dirección de Talento Humano',
    );
    assert.equal(
        formatSigaText('DEPARTAMENTO DE PROTECCIÓN CIVIL IVSS'),
        'Departamento de Protección Civil IVSS',
    );
    assert.equal(
        formatSigaText('OFICIAL DE OPERACIONES II · 1005P', 'sentence'),
        'Oficial de operaciones II · 1005P',
    );
    assert.equal(
        formatSigaText('Juan Carlos De la Cruz'),
        'Juan Carlos De la Cruz',
    );
    assert.equal(
        formatSigaText('ANA MARIA DE LA CRUZ'),
        'Ana Maria de la Cruz',
    );
});

test('groups only numeric cédulas and preserves their digits and leading zeros', () => {
    assert.equal(formatSigaIdentifier('29922172'), '29.922.172');
    assert.equal(formatSigaIdentifier('00012345'), '00.012.345');
    assert.equal(formatSigaIdentifier('V-00012345'), 'V-00012345');
});
