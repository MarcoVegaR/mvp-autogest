import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useEffect } from 'react';

import { index as employeesIndex } from '@/actions/App/Http/Controllers/Payroll/EmployeeDirectoryController';
import {
    index,
    show as receiptShow,
    showAny,
    issueAny,
} from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatSigaText } from '@/lib/siga-display';
import type { BreadcrumbItem, PayrollEmployee, PayrollReceipt } from '@/types';
import DocumentVerification from '../documents/document-verification';
import { formatAmount, formatPaymentDate } from './receipt-display';

type Props = {
    employee: PayrollEmployee;
    receipt: PayrollReceipt;
    verificationCode?: string;
    verificationUrl?: string;
    verificationQrUrl?: string;
    bankAccountLastFour: string | null;
    isHrView?: boolean;
    canIssue?: boolean;
    issuancePreview?: boolean;
};

export default function Show({
    receipt,
    verificationQrUrl,
    bankAccountLastFour,
    isHrView = false,
    canIssue = false,
    issuancePreview = false,
}: Props) {
    const issueForm = useForm({ reason: '' });
    const sameWorkLocation =
        receipt.assigned_unit_name?.trim().toLocaleLowerCase('es-VE') ===
        receipt.work_location_name?.trim().toLocaleLowerCase('es-VE');
    useEffect(() => {
        if (
            (isHrView && !issuancePreview) ||
            new URLSearchParams(window.location.search).get('print') !== '1'
        ) {
            return;
        }

        let cancelled = false;
        const images = Array.from(
            document.querySelectorAll<HTMLImageElement>('.receipt-paper img'),
        );
        void Promise.allSettled([
            ...images.map((image) => image.decode()),
            document.fonts.ready,
        ]).then(() => {
            if (!cancelled) {
                window.print();
            }
        });

        return () => {
            cancelled = true;
        };
    }, [isHrView, issuancePreview, receipt.id]);
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: isHrView ? 'Directorio de empleados' : 'Mis recibos',
            href: isHrView ? employeesIndex.url() : index.url(),
        },
        {
            title: receipt.payroll_name ?? 'Recibo de nómina',
            href: isHrView
                ? showAny.url(receipt.id)
                : receiptShow.url(receipt.id),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Recibo · ${receipt.payroll_name}`} />

            <main className="mx-auto w-full max-w-5xl space-y-4 px-4 py-5 sm:px-6 print:max-w-none print:p-0">
                <nav
                    aria-label="Acciones del recibo"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-3 py-2 print:hidden"
                >
                    <Button variant="outline" size="sm" asChild>
                        <Link href={isHrView ? employeesIndex.url() : index()}>
                            <ArrowLeft />
                            {isHrView
                                ? 'Volver al directorio'
                                : 'Volver a mis recibos'}
                        </Link>
                    </Button>
                    {(!isHrView || issuancePreview) && (
                        <Button
                            onClick={() => window.print()}
                            className="min-h-10"
                        >
                            <Printer /> Imprimir / guardar como PDF
                        </Button>
                    )}
                </nav>

                <article className="payroll-print-paper receipt-paper relative mx-auto w-full max-w-[816px] overflow-hidden bg-white text-[12px] leading-[1.45] text-black shadow-lg">
                    <img
                        src="/images/payroll/chacao-letterhead.png"
                        alt=""
                        aria-hidden="true"
                        className="payroll-letterhead pointer-events-none absolute inset-0 hidden object-fill print:block"
                    />
                    <div className="receipt-content relative z-10 grid gap-5">
                        <header className="flex flex-wrap items-end justify-between gap-3 border-b border-black/15 pb-4">
                            <div>
                                <p className="text-[10px] font-semibold tracking-[0.16em] text-slate-600 uppercase">
                                    Comprobante de remuneración
                                </p>
                                <h1 className="mt-1 text-2xl font-bold tracking-tight">
                                    Recibo de pago
                                </h1>
                                <p className="mt-1 font-medium">
                                    {formatSigaText(
                                        receipt.payroll_name ?? 'Nómina',
                                    )}
                                </p>
                            </div>
                            {receipt.document_number && (
                                <p className="text-right text-[11px]">
                                    <span className="block text-[9px] text-slate-600">
                                        N.º de documento
                                    </span>
                                    <strong>{receipt.document_number}</strong>
                                </p>
                            )}
                        </header>

                        <div className="grid grid-cols-2 gap-x-5 gap-y-3 sm:grid-cols-4">
                            {isHrView && receipt.source_status === 2 && (
                                <div className="col-span-full rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-amber-950">
                                    Procesada en SIGA · No visible para el
                                    trabajador. No se puede emitir mientras
                                    permanezca en este estado.
                                </div>
                            )}
                            <DocumentMeta
                                label="Período"
                                value={receipt.period_label ?? 'No disponible'}
                            />
                            <DocumentMeta
                                label="Fecha de pago"
                                value={formatPaymentDate(receipt.payment_date)}
                            />
                            <DocumentMeta
                                label="Código SIGA"
                                value={receipt.period}
                            />
                            <DocumentMeta
                                label="Ejercicio"
                                value={String(receipt.fiscal_year)}
                            />
                        </div>

                        <section className="receipt-worker grid gap-4 rounded-xl border border-black/15 bg-white/90 p-4 sm:grid-cols-[1fr_1.4fr] sm:p-5">
                            <div className="border-b pb-3 sm:border-r sm:border-b-0 sm:pr-5 sm:pb-0">
                                <p className="text-[9px] font-semibold tracking-wide text-slate-600 uppercase">
                                    Trabajador
                                </p>
                                <h2 className="mt-1 text-lg leading-snug font-semibold">
                                    {receipt.employee_name ??
                                        'Nombre no disponible'}
                                </h2>
                                <p className="mt-1 text-[11px] text-slate-700">
                                    Cédula{' '}
                                    {receipt.national_id ?? 'No disponible'}
                                </p>
                            </div>
                            <div className="grid grid-cols-2 gap-x-4 gap-y-3">
                                <Field
                                    label="Cargo"
                                    value={receipt.job_title}
                                />
                                <Field
                                    label="Condición laboral"
                                    value={receipt.employment_condition_name}
                                />
                                <Field
                                    label="Dirección de adscripción"
                                    value={receipt.assigned_unit_name}
                                />
                                {!sameWorkLocation && (
                                    <Field
                                        label="Ubicación administrativa"
                                        value={receipt.work_location_name}
                                    />
                                )}
                                <Field
                                    label="Grupo de nómina"
                                    value={receipt.payroll_group_name}
                                />
                                {receipt.work_schedule_name && (
                                    <Field
                                        label="Jornada"
                                        value={receipt.work_schedule_name}
                                    />
                                )}
                                {receipt.payment_method && (
                                    <Field
                                        label="Forma de pago"
                                        value={receipt.payment_method}
                                    />
                                )}
                                {bankAccountLastFour && (
                                    <Field
                                        label="Cuenta · últimos cuatro dígitos"
                                        value={bankAccountLastFour}
                                    />
                                )}
                            </div>
                        </section>

                        <table className="receipt-items w-full table-fixed border-collapse text-[10px] wrap-anywhere sm:text-[11px]">
                            <thead>
                                <tr className="border-y border-black/50 bg-slate-100/80 text-left">
                                    <th className="w-[40%] py-2.5">
                                        Conceptos
                                    </th>
                                    <th className="w-[15%] py-2.5 text-right">
                                        Asignación · Bs.
                                    </th>
                                    <th className="w-[15%] py-2.5 text-right">
                                        Deducción · Bs.
                                    </th>
                                    <th className="w-[15%] py-2.5 text-right">
                                        Retención · Bs.
                                    </th>
                                    <th className="w-[15%] py-2.5 text-right">
                                        Aporte patronal · Bs.
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {receipt.items?.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="receipt-item-row border-b border-black/10"
                                    >
                                        <td className="border-b border-black/10 py-2 pr-2 break-words">
                                            <span className="mr-2 inline-block min-w-7 font-medium text-slate-600">
                                                {item.concept_code}
                                            </span>
                                            {item.description}
                                        </td>
                                        <td className="border-b border-black/10 py-2 text-right tabular-nums">
                                            {formatAmount(
                                                item.assignment_amount,
                                            )}
                                        </td>
                                        <td className="border-b border-black/10 py-2 text-right tabular-nums">
                                            {formatAmount(
                                                item.deduction_amount,
                                            )}
                                        </td>
                                        <td className="border-b border-black/10 py-2 text-right tabular-nums">
                                            {formatAmount(
                                                item.withholding_amount,
                                            )}
                                        </td>
                                        <td className="border-b border-black/10 py-2 text-right tabular-nums">
                                            {formatAmount(
                                                item.employer_contribution_amount,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {receipt.items?.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="py-5 text-center"
                                        >
                                            No hay conceptos disponibles.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            <tfoot>
                                <tr className="receipt-total-row border-t border-black/40 font-semibold">
                                    <th className="py-2 text-right">
                                        Totales:
                                    </th>
                                    <td className="py-2 text-right tabular-nums">
                                        {formatAmount(
                                            receipt.assignments_total,
                                        )}
                                    </td>
                                    <td className="py-2 text-right tabular-nums">
                                        {formatAmount(receipt.deductions_total)}
                                    </td>
                                    <td className="py-2 text-right tabular-nums">
                                        {formatAmount(
                                            receipt.withholdings_total,
                                        )}
                                    </td>
                                    <td className="py-2 text-right tabular-nums">
                                        {formatAmount(
                                            receipt.employer_contributions_total,
                                        )}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>

                        <section className="receipt-document-end flex flex-col-reverse items-center gap-4 border-t border-slate-200 pt-4 sm:flex-row sm:justify-between print:flex-row print:justify-between">
                            {(!isHrView || issuancePreview) &&
                                verificationQrUrl && (
                                    <DocumentVerification
                                        qrUrl={verificationQrUrl}
                                    />
                                )}
                            <div className="receipt-net flex w-full max-w-sm items-baseline justify-between gap-4 rounded-md border border-slate-300 bg-slate-50 px-5 py-3 sm:ml-auto print:ml-auto">
                                <span className="text-sm font-medium">
                                    Neto a pagar{' '}
                                    <span className="text-xs text-slate-600">
                                        · Bs.
                                    </span>
                                </span>
                                <span className="text-xl font-bold tracking-tight tabular-nums">
                                    {formatAmount(receipt.net_total)}
                                </span>
                            </div>
                        </section>
                    </div>
                </article>
                {isHrView && !issuancePreview && canIssue && (
                    <section className="mx-auto w-full max-w-[816px] rounded-xl border bg-card p-5 print:hidden">
                        <h2 className="font-semibold">
                            Generar comprobante con QR
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            La emisión quedará registrada antes de mostrar el
                            código verificable.
                        </p>
                        <form
                            className="mt-4 grid gap-3 sm:grid-cols-[1fr_auto]"
                            onSubmit={(event) => {
                                event.preventDefault();
                                issueForm.post(issueAny(receipt.id).url, {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <div className="grid gap-1.5">
                                <label
                                    htmlFor="issuance-reason"
                                    className="text-sm font-medium"
                                >
                                    Motivo o número de trámite
                                </label>
                                <input
                                    id="issuance-reason"
                                    value={issueForm.data.reason}
                                    onChange={(event) =>
                                        issueForm.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    maxLength={500}
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                                />
                                {issueForm.errors.reason && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {issueForm.errors.reason}
                                    </p>
                                )}
                            </div>
                            <Button
                                type="submit"
                                disabled={issueForm.processing}
                                className="self-end"
                            >
                                {issueForm.processing
                                    ? 'Registrando…'
                                    : 'Generar comprobante'}
                            </Button>
                        </form>
                    </section>
                )}
            </main>
        </AppLayout>
    );
}

function Field({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="min-w-0">
            <p className="text-[9px] font-medium text-slate-600">{label}</p>
            <p className="mt-0.5 font-medium break-words">
                {value ?? 'No disponible en SIGA'}
            </p>
        </div>
    );
}

function DocumentMeta({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0">
            <p className="text-[9px] font-medium tracking-wide text-slate-600 uppercase">
                {label}
            </p>
            <p className="mt-1 text-[11px] font-medium break-words">{value}</p>
        </div>
    );
}
