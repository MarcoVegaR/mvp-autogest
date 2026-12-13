const amountFormat = new Intl.NumberFormat('es-VE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 20,
});

const dateFormat = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeZone: 'UTC',
});

export function formatAmount(value: number | null) {
    return value === null ? 'No disponible' : amountFormat.format(value);
}

export function formatPaymentDate(value: string | null) {
    const timestamp = value ? Date.parse(value.slice(0, 10)) : NaN;

    return Number.isFinite(timestamp)
        ? dateFormat.format(timestamp)
        : 'No indicada';
}
