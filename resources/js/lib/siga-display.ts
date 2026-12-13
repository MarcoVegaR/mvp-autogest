const connectors = new Set([
    'A',
    'AL',
    'DE',
    'DEL',
    'E',
    'EL',
    'EN',
    'LA',
    'LAS',
    'LOS',
    'O',
    'PARA',
    'POR',
    'Y',
]);
const acronyms = new Set([
    'ARC',
    'COVID',
    'FANB',
    'IVSS',
    'LOTTT',
    'RRHH',
    'SIGA',
    'SNC',
    'TI',
    'TIC',
    'TSU',
    'UCV',
    'USB',
]);
const romanNumeral =
    /^(?=[IVXLCDM]+$)M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/u;

export function formatSigaText(
    value: string,
    style: 'title' | 'sentence' = 'title',
) {
    if (value !== value.toLocaleUpperCase('es-VE')) {
        return value;
    }

    let first = true;

    return value.replace(/[\p{L}\p{N}]+(?:[./-][\p{L}\p{N}]+)*/gu, (word) => {
        const capitalize =
            first || (style === 'title' && !connectors.has(word));
        first = false;

        if (
            acronyms.has(word) ||
            /[\d./]/u.test(word) ||
            romanNumeral.test(word) ||
            (word.length <= 2 && !connectors.has(word))
        ) {
            return word;
        }

        const lower = word.toLocaleLowerCase('es-VE');

        return capitalize
            ? lower.replace(/^\p{L}/u, (letter) =>
                  letter.toLocaleUpperCase('es-VE'),
              )
            : lower;
    });
}

export function formatSigaIdentifier(value: string) {
    return /^\d+$/u.test(value)
        ? value.replace(/\B(?=(\d{3})+(?!\d))/gu, '.')
        : value;
}
