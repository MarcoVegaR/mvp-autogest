import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BriefcaseBusiness,
    FileBadge,
    FileText,
    Printer,
    ReceiptText,
} from 'lucide-react';

import {
    index as receiptsIndex,
    employmentCertificate,
    issueEmploymentCertificate,
    myArcCertificates,
    show as showReceipt,
} from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import HumanResourcesDashboard from '@/components/human-resources-dashboard';
import type { PeopleDashboard } from '@/components/human-resources-dashboard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatSigaText } from '@/lib/siga-display';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type Position = {
    job_title?: string | null;
    organizational_unit_name?: string | null;
    is_primary?: boolean;
};

type Props = {
    audience: 'worker' | 'human-resources' | 'administrator';
    workerName?: string;
    employee?: {
        name: string | null;
        national_id: string | null;
        hire_date: string | null;
        employment_status: string;
        positions: Position[];
    } | null;
    monthlyNet?: { month: string; net: number }[];
    deductionsTotal?: number;
    deductionConcepts?: {
        concept: string;
        amount: number;
        receiptCount: number;
    }[];
    latestReceipt?: {
        id: number;
        payroll_name: string | null;
        net_total: number | null;
        payment_date: string | null;
        period_label: string;
        fiscal_year: number;
    } | null;
    humanResourcesView?: 'people' | 'payroll';
    canViewPayroll?: boolean;
    peopleDashboard?: PeopleDashboard;
    payrollMonths?: string[];
    payrollDashboard?: {
        month: string;
        lastSync: string | null;
        monthly: { key: string; label: string; net: number }[];
        summary: { net: number; receiptCount: number; payrollCount: number };
        types: {
            code: string;
            name: string;
            receiptCount: number;
            net: number;
        }[];
        topPayrolls: {
            id: string;
            code: string;
            name: string;
            period: string;
            paymentDate: string;
            receiptCount: number;
            net: number;
        }[];
    } | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Panel', href: dashboard() }];
const currency = new Intl.NumberFormat('es-VE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const compactCurrency = new Intl.NumberFormat('es-VE', {
    notation: 'compact',
    maximumFractionDigits: 1,
});
const dateFormat = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeZone: 'UTC',
});

export default function Dashboard({
    audience,
    workerName = 'Trabajador',
    employee,
    monthlyNet = [],
    deductionsTotal = 0,
    deductionConcepts = [],
    latestReceipt,
    humanResourcesView = 'people',
    canViewPayroll = false,
    peopleDashboard,
    payrollMonths = [],
    payrollDashboard = null,
}: Props) {
    const canIssueCertificate = useCan('payroll.certificates.issue-own');
    const canViewCertificate = useCan('payroll.certificates.view-own');
    const certificateError = usePage().props.errors.certificate;

    if (audience === 'worker') {
        const position =
            employee?.positions.find((item) => item.is_primary) ??
            employee?.positions[0];
        const profileChecks = [
            ['Cédula', employee?.national_id],
            ['Fecha de ingreso', employee?.hire_date],
        ];
        const missingProfileData = [
            employee?.national_id,
            employee?.hire_date,
            position?.job_title,
            position?.organizational_unit_name,
        ].some((value) => !value);
        const hasLinkedEmployee = employee !== null && employee !== undefined;

        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <Head title="Mi portal · Autogestión" />
                <main className="mx-auto grid w-full max-w-screen-2xl gap-7 px-4 py-6 sm:px-6 lg:px-8">
                    <header className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">
                                Portal del trabajador
                            </p>
                            <h1 className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                                Bienvenido, {workerName.split(/\s+/u)[0]}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Consulta tus recibos de pago, constancias y
                                datos laborales.
                            </p>
                        </div>
                        {hasLinkedEmployee && (
                            <Badge
                                variant="outline"
                                className="gap-2 rounded-full px-3 py-1.5"
                            >
                                <span className="size-2 rounded-full bg-emerald-600" />
                                Ficha vinculada
                            </Badge>
                        )}
                    </header>

                    {!hasLinkedEmployee && (
                        <div className="rounded-lg border border-amber-500/30 bg-amber-500/5 px-4 py-3 text-sm">
                            Tu ficha laboral aún no está vinculada. Talento
                            Humano podrá habilitar tus servicios cuando se
                            confirme tu identidad en SIGA.
                        </div>
                    )}

                    <section aria-labelledby="worker-services-title">
                        <div className="mb-3 flex items-baseline justify-between gap-3">
                            <div>
                                <h2
                                    id="worker-services-title"
                                    className="font-semibold"
                                >
                                    Tus servicios
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Accede a tus documentos laborales.
                                </p>
                            </div>
                        </div>
                        <div className="grid gap-3 md:grid-cols-3">
                            <ServiceCard
                                href={receiptsIndex.url()}
                                icon={ReceiptText}
                                title="Mis recibos"
                                description="Consulta tus comprobantes de pago."
                                primary
                                disabled={!hasLinkedEmployee}
                            />
                            <ServiceCard
                                href={
                                    canIssueCertificate && canViewCertificate
                                        ? issueEmploymentCertificate.url()
                                        : employmentCertificate.url()
                                }
                                method={
                                    canIssueCertificate && canViewCertificate
                                        ? 'post'
                                        : 'get'
                                }
                                icon={FileBadge}
                                title={
                                    canIssueCertificate && canViewCertificate
                                        ? 'Obtener constancia'
                                        : 'Mi constancia'
                                }
                                description="Constancia de trabajo con QR de verificación."
                                disabled={!hasLinkedEmployee}
                            />
                            <ServiceCard
                                href={myArcCertificates.url()}
                                icon={FileText}
                                title="Mis AR-C"
                                description="Consulta tus comprobantes de retención."
                                disabled={!hasLinkedEmployee}
                            />
                        </div>
                        {certificateError && (
                            <p
                                role="alert"
                                className="mt-3 text-sm text-destructive"
                            >
                                {certificateError}
                            </p>
                        )}
                    </section>

                    <section aria-labelledby="latest-receipt-title">
                        <div className="mb-3">
                            <h2
                                id="latest-receipt-title"
                                className="font-semibold"
                            >
                                Último recibo disponible
                            </h2>
                        </div>
                        <Card className="overflow-hidden border-primary/15 py-0">
                            {latestReceipt ? (
                                <CardContent className="grid gap-5 p-5 sm:grid-cols-[1fr_auto] sm:items-center sm:p-6">
                                    <div className="flex min-w-0 items-start gap-4">
                                        <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/8 text-primary">
                                            <ReceiptText className="size-5" />
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                {formatSigaText(
                                                    latestReceipt.payroll_name ??
                                                        'Recibo de nómina',
                                                )}
                                            </p>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {latestReceipt.period_label}
                                                <span className="px-2 text-border">
                                                    ·
                                                </span>
                                                Pago{' '}
                                                {formatDate(
                                                    latestReceipt.payment_date,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-4 border-t pt-4 sm:justify-end sm:border-0 sm:pt-0">
                                        <div className="sm:text-right">
                                            <p className="text-xs text-muted-foreground">
                                                Neto depositado · Bs.
                                            </p>
                                            <p className="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums">
                                                {formatAmount(
                                                    latestReceipt.net_total,
                                                )}
                                            </p>
                                        </div>
                                        <div className="flex gap-2">
                                            <Button asChild variant="outline">
                                                <Link
                                                    href={showReceipt.url(
                                                        latestReceipt.id,
                                                    )}
                                                >
                                                    Ver recibo
                                                </Link>
                                            </Button>
                                            <Button asChild>
                                                <Link
                                                    href={`${showReceipt.url(latestReceipt.id)}?print=1`}
                                                >
                                                    <Printer />
                                                    Imprimir / guardar PDF
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            ) : (
                                <CardContent className="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                                    <p className="text-sm text-muted-foreground">
                                        {hasLinkedEmployee
                                            ? 'Aún no hay recibos publicados para mostrar.'
                                            : 'El último recibo aparecerá aquí cuando tu ficha esté vinculada.'}
                                    </p>
                                    {hasLinkedEmployee && (
                                        <Button asChild variant="outline">
                                            <Link href={receiptsIndex.url()}>
                                                Ver todos mis recibos
                                            </Link>
                                        </Button>
                                    )}
                                </CardContent>
                            )}
                        </Card>
                    </section>

                    <div className="grid items-start gap-7 xl:grid-cols-[0.9fr_1.1fr]">
                        <section aria-labelledby="employment-profile-title">
                            <div className="mb-3">
                                <h2
                                    id="employment-profile-title"
                                    className="font-semibold"
                                >
                                    Información laboral
                                </h2>
                                <p
                                    aria-hidden="true"
                                    className="invisible mt-1 text-sm"
                                >
                                    Recibos publicados de los últimos 12 meses ·
                                    Bs.
                                </p>
                            </div>
                            <Card className="py-0">
                                <CardContent className="p-5 sm:p-6">
                                    {employee ? (
                                        <>
                                            <div className="flex items-start gap-4 border-b pb-5">
                                                <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary/8 text-primary">
                                                    <BriefcaseBusiness className="size-5" />
                                                </div>
                                                <div className="min-w-0">
                                                    <p className="text-xs text-muted-foreground">
                                                        Ficha SIGA
                                                    </p>
                                                    <h3 className="mt-1 text-lg leading-snug font-semibold">
                                                        {position?.job_title ||
                                                            'Cargo no registrado'}
                                                    </h3>
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        {position?.organizational_unit_name ||
                                                            'Dependencia no registrada'}
                                                    </p>
                                                </div>
                                            </div>
                                            <dl className="grid grid-cols-2 gap-x-4 gap-y-5 pt-5">
                                                {profileChecks.map(
                                                    ([label, value]) => (
                                                        <div
                                                            key={label}
                                                            className="min-w-0"
                                                        >
                                                            <dt className="text-xs text-muted-foreground">
                                                                {label}
                                                            </dt>
                                                            <dd className="mt-1 text-sm font-medium break-words">
                                                                {label ===
                                                                'Fecha de ingreso'
                                                                    ? formatDate(
                                                                          value,
                                                                      )
                                                                    : value ||
                                                                      'No disponible'}
                                                            </dd>
                                                        </div>
                                                    ),
                                                )}
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">
                                                        Condición
                                                    </dt>
                                                    <dd className="mt-1 text-sm font-medium">
                                                        {employee.employment_status ===
                                                        'AC'
                                                            ? 'Personal fijo'
                                                            : employee.employment_status}
                                                    </dd>
                                                </div>
                                            </dl>
                                            {missingProfileData && (
                                                <p className="mt-5 border-t pt-4 text-xs leading-relaxed text-muted-foreground">
                                                    ¿Hay un dato incorrecto o
                                                    incompleto? Solicita su
                                                    revisión a Talento Humano.
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            La información de tu ficha estará
                                            disponible cuando se complete la
                                            vinculación.
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                        </section>

                        <section
                            aria-labelledby="financial-summary-title"
                            className="grid gap-3"
                        >
                            <div>
                                <h2
                                    id="financial-summary-title"
                                    className="font-semibold"
                                >
                                    Resumen de pagos
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Recibos publicados de los últimos 12 meses ·
                                    Bs.
                                </p>
                            </div>
                            <Card className="py-0">
                                <CardContent className="p-4 sm:p-5">
                                    <h3 className="text-sm font-medium">
                                        Ingresos netos por mes
                                    </h3>
                                    {monthlyNet.length > 0 &&
                                    monthlyNet.some((item) => item.net > 0) ? (
                                        <IncomeBarChart data={monthlyNet} />
                                    ) : (
                                        <p className="py-12 text-center text-sm text-muted-foreground">
                                            Aún no hay ingresos publicados en
                                            este período.
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                            <Card className="py-0">
                                <CardContent className="p-4 sm:p-5">
                                    <div className="flex flex-wrap items-end justify-between gap-3 border-b pb-4">
                                        <div>
                                            <h3 className="text-sm font-medium">
                                                Deducciones y retenciones
                                            </h3>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Últimos 12 meses · total por
                                                concepto SIGA
                                            </p>
                                        </div>
                                        <p className="text-right">
                                            <span className="block text-xs text-muted-foreground">
                                                Total · Bs.
                                            </span>
                                            <strong className="text-lg tabular-nums">
                                                {formatAmount(deductionsTotal)}
                                            </strong>
                                        </p>
                                    </div>
                                    {deductionConcepts.length ? (
                                        <ul className="mt-3 grid gap-3 sm:grid-cols-2">
                                            {deductionConcepts.map((item) => (
                                                <li
                                                    key={item.concept}
                                                    className="min-w-0"
                                                >
                                                    <div className="flex justify-between gap-3 text-xs">
                                                        <div className="min-w-0">
                                                            <span className="block truncate">
                                                                {item.concept}
                                                            </span>
                                                            <span className="mt-0.5 block text-[11px] text-muted-foreground">
                                                                En{' '}
                                                                {
                                                                    item.receiptCount
                                                                }{' '}
                                                                {item.receiptCount ===
                                                                1
                                                                    ? 'recibo'
                                                                    : 'recibos'}
                                                            </span>
                                                        </div>
                                                        <span className="shrink-0 font-medium tabular-nums">
                                                            {formatAmount(
                                                                item.amount,
                                                            )}
                                                        </span>
                                                    </div>
                                                    <div className="mt-1.5 h-1 overflow-hidden rounded-full bg-muted">
                                                        <div
                                                            className="h-full rounded-full bg-primary/70"
                                                            style={{
                                                                width: `${Math.max(3, (item.amount / deductionsTotal) * 100)}%`,
                                                            }}
                                                        />
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="py-6 text-center text-sm text-muted-foreground">
                                            Sin deducciones ni retenciones en el
                                            período.
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                        </section>
                    </div>
                </main>
            </AppLayout>
        );
    }

    if (audience === 'human-resources') {
        return (
            <HumanResourcesDashboard
                view={humanResourcesView}
                canViewPayroll={canViewPayroll}
                people={peopleDashboard}
                payrollMonths={payrollMonths}
                payroll={payrollDashboard}
            />
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Panel · Autogestión" />
            <main className="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6">
                <section className="rounded-2xl border bg-card p-6 sm:p-8">
                    <p className="text-sm font-medium text-primary">
                        Autogestión · Alcaldía de Chacao
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                        Panel de administración
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Administra los accesos, la seguridad y la operación del
                        portal.
                    </p>
                </section>
                <section className="rounded-2xl border bg-card p-6">
                    <h2 className="font-semibold">Administración del portal</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Usa la navegación para administrar usuarios, roles,
                        auditoría y sincronización SIGA.
                    </p>
                </section>
            </main>
        </AppLayout>
    );
}

function ServiceCard({
    href,
    method = 'get',
    icon: Icon,
    title,
    description,
    primary = false,
    disabled = false,
}: {
    href: string;
    method?: 'get' | 'post';
    icon: typeof ReceiptText;
    title: string;
    description: string;
    primary?: boolean;
    disabled?: boolean;
}) {
    const content = (
        <>
            <span
                className={`flex size-10 shrink-0 items-center justify-center rounded-lg ${primary && !disabled ? 'bg-primary text-primary-foreground' : 'bg-primary/8 text-primary'}`}
            >
                <Icon className="size-5" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">{title}</span>
                <span
                    className={`mt-1 block text-xs leading-relaxed ${primary && !disabled ? 'text-primary-foreground/80' : 'text-muted-foreground'}`}
                >
                    {description}
                </span>
                {disabled && (
                    <span className="mt-1 block text-[11px] font-medium text-muted-foreground">
                        Disponible al vincular tu ficha
                    </span>
                )}
            </span>
            {!disabled && <ArrowUpRight className="size-4 shrink-0" />}
        </>
    );

    if (disabled) {
        return (
            <div
                aria-disabled="true"
                className="flex min-h-24 items-center gap-3 rounded-xl border bg-muted/30 p-4 text-muted-foreground"
            >
                {content}
            </div>
        );
    }

    return (
        <Link
            href={href}
            as={method === 'post' ? 'button' : 'a'}
            method={method}
            className={`flex min-h-24 w-full items-center gap-3 rounded-xl border p-4 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-loading:pointer-events-none data-loading:opacity-70 ${primary ? 'border-primary bg-primary text-primary-foreground hover:bg-primary/90' : 'bg-card hover:border-primary/30 hover:bg-muted/40'}`}
        >
            {content}
        </Link>
    );
}

function IncomeBarChart({ data }: { data: { month: string; net: number }[] }) {
    const maximum = Math.max(...data.map((item) => item.net), 1);
    const chartHeight = 190;
    const plotTop = 12;
    const plotBottom = 157;
    const plotHeight = plotBottom - plotTop;
    const plotLeft = 62;
    const plotRight = 886;
    const slotWidth = (plotRight - plotLeft) / data.length;
    const barWidth = Math.min(34, slotWidth * 0.58);
    const ticks = [maximum, maximum * 0.5, 0];

    return (
        <div className="mt-2 w-full overflow-hidden">
            <svg
                viewBox={`0 0 900 ${chartHeight}`}
                role="img"
                aria-label="Gráfico de barras de ingresos netos mensuales en bolívares"
                className="h-auto w-full"
            >
                {ticks.map((tick) => {
                    const y = plotBottom - (tick / maximum) * plotHeight;

                    return (
                        <g key={tick}>
                            <line
                                x1={plotLeft}
                                y1={y}
                                x2={plotRight}
                                y2={y}
                                className="stroke-border"
                                strokeDasharray={tick === 0 ? undefined : '3 5'}
                            />
                            <text
                                x={plotLeft - 8}
                                y={y + 4}
                                textAnchor="end"
                                className="fill-muted-foreground"
                                fontSize="11"
                            >
                                {compactCurrency.format(tick)}
                            </text>
                        </g>
                    );
                })}
                {data.map((item, index) => {
                    const x =
                        plotLeft +
                        slotWidth * index +
                        (slotWidth - barWidth) / 2;
                    const height = (item.net / maximum) * plotHeight;
                    const month = item.month.split(' ')[0];

                    return (
                        <g key={`${item.month}-${index}`}>
                            {item.net > 0 && (
                                <rect
                                    x={x}
                                    y={plotBottom - height}
                                    width={barWidth}
                                    height={height}
                                    rx="4"
                                    className="fill-primary"
                                />
                            )}
                            <text
                                x={x + barWidth / 2}
                                y="181"
                                textAnchor="middle"
                                className="fill-muted-foreground"
                                fontSize="10"
                            >
                                {month}
                            </text>
                        </g>
                    );
                })}
            </svg>
            <p className="text-right text-[11px] text-muted-foreground">
                Ingresos netos por mes · Bs.
            </p>
        </div>
    );
}

function formatAmount(amount: number | null): string {
    return amount === null ? 'No disponible' : currency.format(amount);
}

function formatDate(date: string | null | undefined): string {
    if (!date) {
        return 'No disponible';
    }

    const timestamp = Date.parse(date.slice(0, 10));

    return Number.isFinite(timestamp)
        ? dateFormat.format(timestamp)
        : 'No disponible';
}
