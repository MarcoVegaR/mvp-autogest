import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowUpRight,
    CalendarDays,
    Printer,
    ReceiptText,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { index as employeesIndex } from '@/actions/App/Http/Controllers/Payroll/EmployeeDirectoryController';
import {
    employeeReceipts,
    index,
    show,
    showAny,
} from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import { PageHeader } from '@/components/system/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { LaravelPagination } from '@/components/ui/pagination';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { formatSigaText } from '@/lib/siga-display';
import { dashboard } from '@/routes';
import type {
    BreadcrumbItem,
    PaginatedPayrollReceipts,
    PayrollEmployee,
} from '@/types';
import { formatAmount, formatPaymentDate } from './receipt-display';

type Props = {
    employee: PayrollEmployee;
    receipts: PaginatedPayrollReceipts;
    filters: { year?: number; month?: number; period?: string };
    years: number[];
    periods: { value: string; label: string }[];
    isHrView?: boolean;
};

const monthFormat = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    timeZone: 'UTC',
});
const months = Array.from({ length: 12 }, (_, index) => ({
    value: index + 1,
    label: monthFormat.format(new Date(Date.UTC(2026, index, 1))),
}));

function paymentMonthLabel(value: string): string {
    if (value === 'unknown') {
        return 'Fecha de pago no indicada';
    }

    const [year, month] = value.split('-').map(Number);

    const label = new Intl.DateTimeFormat('es-VE', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, 1)));

    return label.replace(/^\p{L}/u, (letter) =>
        letter.toLocaleUpperCase('es-VE'),
    );
}

export default function Index({
    employee,
    receipts,
    filters,
    years,
    periods,
    isHrView = false,
}: Props) {
    const [year, setYear] = useState(String(filters.year ?? ''));
    const [period, setPeriod] = useState(String(filters.month ?? ''));
    const filteredEmpty =
        years.length > 0 && (filters.year || filters.month || filters.period);
    const hasActiveFilters = Boolean(year || period || filters.period);
    const groupedReceipts = receipts.data.reduce<
        Record<string, typeof receipts.data>
    >((groups, receipt) => {
        const month = receipt.payment_date?.slice(0, 7) ?? 'unknown';
        (groups[month] ??= []).push(receipt);

        return groups;
    }, {});
    const paymentMonths = Object.keys(groupedReceipts).sort((first, second) =>
        second.localeCompare(first),
    );

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: isHrView ? 'Directorio de empleados' : 'Mis recibos',
            href: isHrView ? employeesIndex.url() : index.url(),
        },
    ];

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            isHrView ? employeeReceipts(employee.id).url : index.url(),
            {
                year: year || undefined,
                month: period || undefined,
                ...(isHrView ? { filtering: 1 } : {}),
            },
            { preserveState: true, replace: true },
        );
    }

    function clearFilters() {
        setYear('');
        setPeriod('');
        router.get(
            isHrView ? employeeReceipts(employee.id).url : index.url(),
            isHrView ? { filtering: 1 } : {},
            { preserveState: true, replace: true },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head
                title={
                    isHrView
                        ? `Recibos de ${employee.name}`
                        : 'Mis recibos de nómina'
                }
            />

            <main className="mx-auto w-full max-w-5xl space-y-5 px-4 py-6 sm:px-6">
                <PageHeader
                    title={
                        isHrView
                            ? `Recibos de ${employee.name}`
                            : 'Mis recibos de pago'
                    }
                    description={
                        isHrView
                            ? `Consulta de Talento Humano · Cédula ${employee.national_id}`
                            : 'Consulta tus comprobantes de nómina.'
                    }
                    className="border-b pb-5"
                    actions={
                        <>
                            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                <CalendarDays className="size-4 text-primary" />
                                <span>
                                    <strong className="text-foreground">
                                        {receipts.total}
                                    </strong>{' '}
                                    {receipts.total === 1
                                        ? 'recibo disponible'
                                        : 'recibos disponibles'}
                                </span>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={
                                        isHrView
                                            ? employeesIndex()
                                            : dashboard()
                                    }
                                >
                                    <ArrowLeft className="size-4" />
                                    {isHrView
                                        ? 'Volver al directorio'
                                        : 'Volver al panel'}
                                </Link>
                            </Button>
                        </>
                    }
                />

                <Card className="gap-0 overflow-hidden py-0">
                    <CardHeader className="flex flex-col gap-4 border-b border-border py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="text-base">
                                Historial de recibos
                            </CardTitle>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Ordenados por fecha de pago, del más reciente al
                                más antiguo.
                            </p>
                        </div>
                        <form
                            onSubmit={applyFilters}
                            className="grid grid-cols-2 gap-2 sm:flex sm:flex-row"
                        >
                            <label className="sr-only" htmlFor="payroll-year">
                                Ejercicio
                            </label>
                            <select
                                id="payroll-year"
                                value={year}
                                onChange={(event) => {
                                    setYear(event.target.value);

                                    setPeriod('');
                                }}
                                className="h-10 rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option value="">Todos los ejercicios</option>
                                {years.map((item) => (
                                    <option key={item} value={item}>
                                        {item}
                                    </option>
                                ))}
                            </select>
                            <label className="sr-only" htmlFor="payroll-period">
                                Mes del período
                            </label>
                            <select
                                id="payroll-period"
                                value={period}
                                onChange={(event) =>
                                    setPeriod(event.target.value)
                                }
                                className="h-10 rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option value="">
                                    Todos los meses del período
                                </option>
                                {months.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <Button
                                type="submit"
                                variant="secondary"
                                className="col-span-2 min-h-10 sm:col-span-1"
                            >
                                Aplicar
                            </Button>
                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={clearFilters}
                                    className="col-span-2 min-h-10 sm:col-span-1"
                                >
                                    <RotateCcw />
                                    Limpiar filtros
                                </Button>
                            )}
                        </form>
                    </CardHeader>

                    <CardContent className="p-0">
                        {receipts.data.length === 0 ? (
                            <EmptyState
                                icon={ReceiptText}
                                title={
                                    filteredEmpty
                                        ? 'No hay recibos para los filtros seleccionados'
                                        : isHrView
                                          ? 'No hay recibos para mostrar'
                                          : 'No tienes recibos para consultar'
                                }
                                description={
                                    filteredEmpty
                                        ? 'Elige otro ejercicio o cambia el filtro de período.'
                                        : 'Cuando haya documentos publicados, aparecerán aquí.'
                                }
                                className="px-6"
                            />
                        ) : (
                            <div>
                                {paymentMonths.map((month) => (
                                    <section key={month}>
                                        <h2 className="flex items-center justify-between gap-3 border-y border-l-2 border-l-primary bg-primary/[0.045] px-4 py-3 sm:px-6">
                                            <span className="text-sm font-semibold text-foreground">
                                                {paymentMonthLabel(month)}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {groupedReceipts[month].length}{' '}
                                                {groupedReceipts[month]
                                                    .length === 1
                                                    ? 'recibo'
                                                    : 'recibos'}
                                            </span>
                                        </h2>
                                        <div className="divide-y divide-border">
                                            {groupedReceipts[month].map(
                                                (receipt) => (
                                                    <article
                                                        key={receipt.id}
                                                        className="grid gap-4 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center sm:px-6"
                                                    >
                                                        <Link
                                                            href={
                                                                isHrView
                                                                    ? showAny(
                                                                          receipt.id,
                                                                      )
                                                                    : show(
                                                                          receipt.id,
                                                                      )
                                                            }
                                                            className="group flex min-w-0 items-start gap-3 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                        >
                                                            <span className="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-lg border bg-background text-primary transition-colors group-hover:border-primary/30 group-hover:bg-primary/5">
                                                                <ReceiptText className="size-5" />
                                                            </span>
                                                            <span className="min-w-0 space-y-1">
                                                                <span className="block">
                                                                    <span className="font-semibold">
                                                                        {formatSigaText(
                                                                            receipt.payroll_name ??
                                                                                `Nómina ${receipt.payroll_code}`,
                                                                        )}
                                                                    </span>
                                                                </span>
                                                                {isHrView &&
                                                                    receipt.source_status ===
                                                                        2 && (
                                                                        <span className="inline-flex rounded-full border border-amber-600/25 bg-amber-500/10 px-2 py-0.5 text-xs font-medium text-amber-800 dark:text-amber-300">
                                                                            {
                                                                                'Procesada en SIGA · No visible para el trabajador'
                                                                            }
                                                                        </span>
                                                                    )}
                                                                <span className="block text-sm text-muted-foreground">
                                                                    {receipt.period_label ??
                                                                        periods.find(
                                                                            (
                                                                                item,
                                                                            ) =>
                                                                                item.value ===
                                                                                receipt.period,
                                                                        )
                                                                            ?.label ??
                                                                        'Período no disponible'}
                                                                    {receipt.document_number &&
                                                                        ` · Documento ${receipt.document_number}`}
                                                                </span>
                                                                <span className="block text-xs text-muted-foreground">
                                                                    Pago{' '}
                                                                    {formatPaymentDate(
                                                                        receipt.payment_date,
                                                                    )}
                                                                </span>
                                                            </span>
                                                        </Link>
                                                        <div className="pl-[3.25rem] sm:pl-0 sm:text-right">
                                                            <p className="text-xs text-muted-foreground">
                                                                Neto a pagar ·
                                                                Bs.
                                                            </p>
                                                            <p className="text-lg font-semibold tracking-tight tabular-nums">
                                                                {formatAmount(
                                                                    receipt.net_total,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <div className="grid grid-cols-2 gap-2 pl-[3.25rem] sm:flex sm:pl-0">
                                                            <Button
                                                                asChild
                                                                variant="outline"
                                                                size="sm"
                                                                className="min-h-10"
                                                            >
                                                                <Link
                                                                    href={
                                                                        isHrView
                                                                            ? showAny(
                                                                                  receipt.id,
                                                                              )
                                                                            : show(
                                                                                  receipt.id,
                                                                              )
                                                                    }
                                                                >
                                                                    <ArrowUpRight />
                                                                    Ver recibo
                                                                </Link>
                                                            </Button>
                                                            {!isHrView && (
                                                                <Button
                                                                    asChild
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    className="min-h-10"
                                                                >
                                                                    <Link
                                                                        href={show(
                                                                            receipt.id,
                                                                            {
                                                                                query: {
                                                                                    print: 1,
                                                                                },
                                                                            },
                                                                        )}
                                                                    >
                                                                        <Printer />
                                                                        Imprimir
                                                                        /
                                                                        guardar
                                                                        PDF
                                                                    </Link>
                                                                </Button>
                                                            )}
                                                        </div>
                                                    </article>
                                                ),
                                            )}
                                        </div>
                                    </section>
                                ))}
                            </div>
                        )}
                    </CardContent>

                    {receipts.last_page > 1 && (
                        <>
                            <Separator />
                            <div className="px-4 py-4">
                                <LaravelPagination
                                    links={receipts.links}
                                    from={receipts.from}
                                    to={receipts.to}
                                    total={receipts.total}
                                />
                            </div>
                        </>
                    )}
                </Card>
                <p className="text-center text-xs text-muted-foreground">
                    El detalle conserva la información original de SIGA,
                    incluidos cargo y dependencia.
                </p>
            </main>
        </AppLayout>
    );
}
