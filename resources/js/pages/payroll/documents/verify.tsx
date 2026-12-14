import { Head } from '@inertiajs/react';
import { Info, ShieldAlert, ShieldCheck, ShieldX } from 'lucide-react';

import { formatSigaText } from '@/lib/siga-display';
import { formatAmount, formatPaymentDate } from '../receipts/receipt-display';

type Props = {
    valid: boolean;
    documentType: string;
    reference: string;
    issuedAt: string;
    status: 'issued' | 'superseded' | 'annulled';
    experimental: boolean;
    period: string | null;
    comparison: {
        holder: string | null;
        jobTitle?: string | null;
        unit?: string | null;
        hireDate?: string | null;
        issuer?: string | null;
        documentNumber?: string | null;
        netTotal?: number | null;
    } | null;
};

const documentLabels: Record<string, string> = {
    receipt: 'Recibo de nómina',
    certificate: 'Constancia de trabajo',
    arc: 'AR-C',
};

const verificationStates = {
    issued: {
        title: 'Emisión vigente',
        description: 'La emisión está registrada y sus datos no han cambiado.',
        icon: ShieldCheck,
        style: 'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100',
    },
    superseded: {
        title: 'Emisión sustituida',
        description:
            'Se emitió una versión posterior. Solicita el documento actualizado a su titular.',
        icon: ShieldAlert,
        style: 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100',
    },
    annulled: {
        title: 'Emisión anulada',
        description:
            'Este documento ya no está vigente. Consulta con Talento Humano si necesitas aclarar su estado.',
        icon: ShieldX,
        style: 'border-red-200 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950 dark:text-red-100',
    },
    invalid: {
        title: 'No se pudo verificar la emisión',
        description:
            'No pudimos confirmar la integridad del registro. Consulta con Talento Humano antes de utilizar el documento.',
        icon: ShieldAlert,
        style: 'border-red-200 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950 dark:text-red-100',
    },
};

const issuedAtFormat = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeStyle: 'short',
    timeZone: 'America/Caracas',
});

export default function VerifyDocument({
    valid,
    documentType,
    reference,
    issuedAt,
    status,
    experimental,
    period,
    comparison,
}: Props) {
    const documentLabel = documentLabels[documentType] ?? 'Documento';
    const result = verificationStates[valid ? status : 'invalid'];
    const ResultIcon = result.icon;
    const comparisonFields = comparison
        ? [
              [
                  'Cargo',
                  comparison.jobTitle && formatSigaText(comparison.jobTitle),
              ],
              [
                  'Adscripción',
                  comparison.unit && formatSigaText(comparison.unit),
              ],
              [
                  'Fecha de ingreso',
                  comparison.hireDate && formatPaymentDate(comparison.hireDate),
              ],
              ['Firmante', comparison.issuer],
              ['Número de recibo', comparison.documentNumber],
              [
                  'Neto a pagar',
                  comparison.netTotal != null
                      ? `Bs. ${formatAmount(comparison.netTotal)}`
                      : null,
              ],
          ].filter(([, value]) => value)
        : [];

    return (
        <>
            <Head title={`Verificación de ${documentLabel.toLowerCase()}`} />
            <div className="min-h-dvh bg-stone-100 text-stone-900 dark:bg-stone-950 dark:text-stone-100">
                <header className="border-t-4 border-t-[#f08319] bg-[#292725] text-white">
                    <div className="mx-auto flex max-w-3xl items-center gap-4 px-5 py-5 sm:px-8">
                        <div className="grid size-14 shrink-0 place-items-center rounded-md bg-white p-2">
                            <img
                                src="/images/payroll/chacao-logo.png"
                                alt=""
                                width={300}
                                height={246}
                                className="h-auto w-full"
                            />
                        </div>
                        <div>
                            <p className="text-xs font-semibold tracking-wider text-[#ffb36e] uppercase">
                                Autogestión · Chacao
                            </p>
                            <p className="mt-1 text-sm font-medium sm:text-base">
                                Alcaldía del Municipio Chacao
                            </p>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-3xl px-5 py-8 sm:px-8 sm:py-14">
                    <section
                        aria-labelledby="document-title"
                        className="overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900"
                    >
                        <div className="border-b border-stone-200 px-5 py-7 sm:px-9 sm:py-9 dark:border-stone-800">
                            <p className="text-xs font-semibold tracking-wider text-stone-600 uppercase dark:text-stone-400">
                                Verificación de documentos
                            </p>
                            <h1
                                id="document-title"
                                className="mt-2 font-serif text-3xl font-semibold tracking-tight sm:text-4xl"
                            >
                                {documentLabel}
                            </h1>
                        </div>

                        <div className="space-y-6 p-5 sm:p-9">
                            <div
                                className={`flex items-start gap-3 rounded-lg border border-l-4 p-4 sm:p-5 ${result.style}`}
                            >
                                <ResultIcon
                                    aria-hidden="true"
                                    className="mt-0.5 size-6 shrink-0"
                                />
                                <div>
                                    <h2 className="font-semibold">
                                        {result.title}
                                    </h2>
                                    <p className="mt-1 text-sm leading-relaxed">
                                        {result.description}
                                    </p>
                                </div>
                            </div>

                            {comparison && (
                                <section
                                    aria-labelledby="comparison-title"
                                    className="border-b border-stone-200 pb-6 dark:border-stone-800"
                                >
                                    <h2
                                        id="comparison-title"
                                        className="text-sm font-semibold"
                                    >
                                        Datos de la emisión original
                                    </h2>
                                    <dl className="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                                        <div className="sm:col-span-2">
                                            <dt className="text-stone-600 dark:text-stone-400">
                                                Titular
                                            </dt>
                                            <dd className="mt-1 text-xl font-semibold">
                                                {comparison.holder ??
                                                    'No disponible'}
                                            </dd>
                                        </div>
                                        {comparisonFields.map(
                                            ([label, value]) => (
                                                <div key={label}>
                                                    <dt className="text-stone-600 dark:text-stone-400">
                                                        {label}
                                                    </dt>
                                                    <dd className="mt-1 font-medium">
                                                        {value}
                                                    </dd>
                                                </div>
                                            ),
                                        )}
                                    </dl>
                                </section>
                            )}

                            <dl className="grid gap-5 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="text-stone-600 dark:text-stone-400">
                                        Referencia
                                    </dt>
                                    <dd className="mt-1 font-mono font-semibold tracking-wider">
                                        {reference}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-stone-600 dark:text-stone-400">
                                        Fecha de emisión
                                    </dt>
                                    <dd className="mt-1 font-medium">
                                        <time dateTime={issuedAt}>
                                            {issuedAtFormat.format(
                                                new Date(issuedAt),
                                            )}
                                        </time>
                                    </dd>
                                </div>
                                {period && (
                                    <div>
                                        <dt className="text-stone-600 dark:text-stone-400">
                                            Período
                                        </dt>
                                        <dd className="mt-1 font-medium">
                                            {period}
                                        </dd>
                                    </div>
                                )}
                            </dl>

                            {experimental && (
                                <div className="flex items-start gap-2 rounded-md bg-stone-100 p-3 text-sm dark:bg-stone-800">
                                    <Info
                                        aria-hidden="true"
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    <p>
                                        <strong>Documento experimental.</strong>{' '}
                                        Esta consulta no constituye una firma
                                        electrónica ni otorga validez oficial.
                                    </p>
                                </div>
                            )}
                        </div>
                    </section>

                    <footer className="mt-5 text-sm leading-relaxed text-stone-600 dark:text-stone-400">
                        Compara los datos de esta página con tu copia. Si alguno
                        no coincide, no la aceptes como válida. Un código QR
                        puede copiarse de otro documento.
                    </footer>
                </main>
            </div>
        </>
    );
}
