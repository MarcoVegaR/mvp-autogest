import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowUpRight,
    BriefcaseBusiness,
    Building2,
    ChevronDown,
    ChevronRight,
    Clock3,
    ReceiptText,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatSigaText } from '@/lib/siga-display';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/payroll/employees';
import type { BreadcrumbItem } from '@/types';

type EmployeeSummary = {
    id: number;
    name: string;
    hireDate: string;
    unit: string | null;
};

export type DirectionNode = {
    key: string;
    code: string | null;
    name: string;
    fixed: number;
    contracted: number;
    total: number;
    directFixed: number;
    directContracted: number;
    children: DirectionNode[];
};

export type PeopleDashboard = {
    totalObserved: number;
    activeTotal: number;
    identityPendingTotal: number;
    fixedTotal: number;
    contractedTotal: number;
    otherStatuses: number;
    unassignedTotal: number;
    hireDateMissingTotal: number;
    directionCount: number;
    lastSync: string | null;
    categories: { status: string; label: string; count: number }[];
    tenureRanges: { key: string; label: string; count: number }[];
    directions: DirectionNode[];
    oldest: EmployeeSummary[];
    newest: EmployeeSummary[];
};

type PayrollDashboard = {
    month: string;
    lastSync: string | null;
    monthly: { key: string; label: string; net: number }[];
    summary: { net: number; receiptCount: number; payrollCount: number };
    types: { code: string; name: string; receiptCount: number; net: number }[];
    topPayrolls: {
        id: string;
        code: string;
        name: string;
        paymentDate: string;
        receiptCount: number;
        net: number;
    }[];
};

type Props = {
    view: 'people' | 'payroll';
    canViewPayroll: boolean;
    people?: PeopleDashboard;
    payrollMonths: string[];
    payroll: PayrollDashboard | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Panel', href: dashboard() }];
const countFormat = new Intl.NumberFormat('es-VE');
const currencyFormat = new Intl.NumberFormat('es-VE', {
    style: 'currency',
    currency: 'VES',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const shortDate = new Intl.DateTimeFormat('es-VE', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const longDate = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeZone: 'UTC',
});
const monthDate = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatAmount(value: number): string {
    return currencyFormat.format(value);
}

function formatMonth(value: string): string {
    return monthDate.format(new Date(`${value}-01T00:00:00Z`));
}

function directoryHref(query: Record<string, string | string[]>): string {
    return index.url({ query });
}

function StaffCounts({
    fixed,
    contracted,
    filters,
}: {
    fixed: number;
    contracted: number;
    filters: Record<string, string | string[]> | null;
}) {
    return (
        <div className="ml-6 flex flex-wrap gap-x-4 text-xs text-muted-foreground">
            {(['fixed', 'contracted'] as const).map((type) => {
                const count = type === 'fixed' ? fixed : contracted;
                const label = type === 'fixed' ? 'Fijos' : 'Contratados';
                const content = `${label}: ${countFormat.format(count)}`;

                return filters && count > 0 ? (
                    <Link
                        key={type}
                        href={directoryHref({ ...filters, type })}
                        className="hover:text-primary hover:underline"
                    >
                        {content}
                    </Link>
                ) : (
                    <span key={type}>{content}</span>
                );
            })}
        </div>
    );
}

function employeeHref(employeeId: number): string {
    return show(employeeId).url;
}

export default function HumanResourcesDashboard({
    view,
    canViewPayroll,
    people,
    payrollMonths,
    payroll,
}: Props) {
    const lastSync = view === 'payroll' ? payroll?.lastSync : people?.lastSync;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head
                title={`Talento Humano · ${view === 'payroll' ? 'Nómina' : 'Personal'}`}
            />
            <main className="mx-auto grid w-full max-w-screen-2xl gap-4 px-4 py-5 sm:px-6 lg:px-8">
                <header className="grid gap-4 border-b pb-4 md:grid-cols-[1fr_auto] md:items-end">
                    <div className="grid gap-4">
                        <div>
                            <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">
                                Alcaldía de Chacao · Talento Humano
                            </p>
                            <h1 className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                                {view === 'payroll'
                                    ? 'Lectura de nómina'
                                    : 'Personas y estructura'}
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                                {view === 'payroll'
                                    ? 'Montos de recibos autorizados y sincronizados desde SIGA. La autorización no confirma que el pago haya sido ejecutado.'
                                    : 'Composición, distribución y antigüedad de la plantilla observada.'}
                            </p>
                        </div>
                        <nav
                            aria-label="Secciones del panel"
                            className="flex w-full max-w-sm border-b sm:w-fit"
                        >
                            <Link
                                href={dashboard({ query: { view: 'people' } })}
                                aria-current={
                                    view === 'people' ? 'page' : undefined
                                }
                                className={`relative flex min-w-0 flex-1 items-center justify-center gap-2 px-4 py-2.5 text-sm transition-colors after:absolute after:inset-x-3 after:-bottom-px after:h-0.5 after:rounded-full after:content-[''] focus-visible:z-10 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-w-32 ${view === 'people' ? 'font-semibold text-foreground after:bg-primary' : 'text-muted-foreground after:bg-transparent hover:text-foreground'}`}
                            >
                                <UsersRound
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Personal
                            </Link>
                            {canViewPayroll && (
                                <Link
                                    href={dashboard({
                                        query: { view: 'payroll' },
                                    })}
                                    aria-current={
                                        view === 'payroll' ? 'page' : undefined
                                    }
                                    className={`relative flex min-w-0 flex-1 items-center justify-center gap-2 px-4 py-2.5 text-sm transition-colors after:absolute after:inset-x-3 after:-bottom-px after:h-0.5 after:rounded-full after:content-[''] focus-visible:z-10 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-w-32 ${view === 'payroll' ? 'font-semibold text-foreground after:bg-primary' : 'text-muted-foreground after:bg-transparent hover:text-foreground'}`}
                                >
                                    <ReceiptText
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Nómina
                                </Link>
                            )}
                        </nav>
                    </div>
                    <div className="flex flex-wrap items-center gap-3 md:justify-end">
                        <p className="text-xs text-muted-foreground">
                            {lastSync
                                ? `Corte SIGA · ${longDate.format(new Date(lastSync))}`
                                : 'Sin sincronización aplicada'}
                        </p>
                        {view === 'people' && (
                            <Button asChild size="sm">
                                <Link href={index()}>
                                    Abrir directorio <ArrowUpRight />
                                </Link>
                            </Button>
                        )}
                        {view === 'payroll' && payroll && canViewPayroll && (
                            <PayrollMonthSelect
                                payroll={payroll}
                                months={payrollMonths}
                            />
                        )}
                    </div>
                </header>
                {view === 'payroll' && payroll && canViewPayroll ? (
                    <PayrollView payroll={payroll} />
                ) : people ? (
                    <PeopleView people={people} />
                ) : (
                    <p
                        role="status"
                        className="py-12 text-center text-sm text-muted-foreground"
                    >
                        No hay datos disponibles para esta vista.
                    </p>
                )}
            </main>
        </AppLayout>
    );
}

function PeopleView({ people }: { people: PeopleDashboard }) {
    const [directionsOpen, setDirectionsOpen] = useState(false);
    const [selectedDirection, setSelectedDirection] = useState<string | null>(
        null,
    );
    const categories = people.categories.filter(({ status }) =>
        ['JU', 'PE', 'PS'].includes(status),
    );
    const maxDirectionTotal = Math.max(
        ...people.directions.map((direction) => direction.total),
        1,
    );
    const rankedDirections = people.directions.slice(0, 6);

    return (
        <>
            <section className="grid gap-3 lg:grid-cols-12">
                <Card className="lg:col-span-7">
                    <CardHeader className="gap-1 pb-3">
                        <div className="flex items-center gap-2 text-xs font-medium text-muted-foreground">
                            <BriefcaseBusiness className="size-4" />
                            Plantilla activa
                        </div>
                        <CardTitle className="text-3xl tabular-nums">
                            {countFormat.format(people.activeTotal)}
                        </CardTitle>
                        <CardDescription>
                            {countFormat.format(people.fixedTotal)} fijos ·{' '}
                            {countFormat.format(people.contractedTotal)}{' '}
                            contratados
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 pt-0">
                        <div
                            aria-label={`${people.fixedTotal} personas fijas y ${people.contractedTotal} contratadas`}
                            className="flex h-2.5 overflow-hidden rounded-full bg-muted"
                            role="img"
                        >
                            <span
                                className="bg-emerald-700 dark:bg-emerald-500"
                                style={{
                                    width: `${(people.fixedTotal / Math.max(people.activeTotal, 1)) * 100}%`,
                                }}
                            />
                            <span
                                className="bg-chart-1"
                                style={{
                                    width: `${(people.contractedTotal / Math.max(people.activeTotal, 1)) * 100}%`,
                                }}
                            />
                        </div>
                        <div className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                            <Link
                                href={directoryHref({
                                    scope: 'active',
                                    type: 'fixed',
                                })}
                                className="inline-flex items-center gap-2 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span className="size-2.5 rounded-sm bg-emerald-700 dark:bg-emerald-500" />
                                Fijos{' '}
                                <strong className="tabular-nums">
                                    {countFormat.format(people.fixedTotal)}
                                </strong>
                            </Link>
                            <Link
                                href={directoryHref({
                                    scope: 'active',
                                    type: 'contracted',
                                })}
                                className="inline-flex items-center gap-2 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span className="size-2.5 rounded-sm bg-chart-1" />
                                Contratados{' '}
                                <strong className="tabular-nums">
                                    {countFormat.format(people.contractedTotal)}
                                </strong>
                            </Link>
                        </div>
                    </CardContent>
                </Card>

                <Card className="lg:col-span-5">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <UsersRound className="size-4 text-primary" />
                            Otras situaciones laborales
                        </CardTitle>
                        <CardDescription>
                            {countFormat.format(
                                categories.reduce(
                                    (total, item) => total + item.count,
                                    0,
                                ),
                            )}{' '}
                            fichas observadas
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 divide-y pt-0">
                        {categories.map((category) => (
                            <Link
                                key={category.status}
                                href={directoryHref({
                                    scope: 'observed',
                                    status: category.status,
                                })}
                                className="flex items-center justify-between gap-4 rounded-sm py-2 text-sm transition-colors hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span>{category.label}</span>
                                <span className="font-semibold tabular-nums">
                                    {countFormat.format(category.count)}
                                </span>
                            </Link>
                        ))}
                    </CardContent>
                </Card>
            </section>

            <Card>
                <CardHeader className="flex-row items-center justify-between gap-4 pb-3">
                    <div className="grid gap-1">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <Building2 className="size-4 text-primary" />
                            Personal por dirección
                        </CardTitle>
                        <CardDescription>
                            Principales direcciones · escala común de 0 a{' '}
                            {countFormat.format(maxDirectionTotal)} personas
                        </CardDescription>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            setSelectedDirection(null);
                            setDirectionsOpen(true);
                        }}
                    >
                        Explorar {countFormat.format(people.directionCount)}
                    </Button>
                </CardHeader>
                <CardContent className="grid gap-1 pt-0">
                    {rankedDirections.map((direction) => (
                        <button
                            key={direction.key}
                            type="button"
                            className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 rounded-md px-2 py-2 text-left transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:grid-cols-[minmax(0,1fr)_minmax(8rem,20rem)_auto]"
                            onClick={() => {
                                setSelectedDirection(direction.code);
                                setDirectionsOpen(true);
                            }}
                        >
                            <span className="col-start-1 row-start-1 min-w-0 truncate text-sm font-medium">
                                {formatSigaText(direction.name)}
                            </span>
                            <span
                                className="col-span-2 col-start-1 row-start-2 flex h-1.5 max-w-md overflow-hidden rounded-full bg-muted sm:col-span-1 sm:col-start-2 sm:row-start-1"
                                role="img"
                                aria-label={`${countFormat.format(direction.fixed)} fijos y ${countFormat.format(direction.contracted)} contratados`}
                            >
                                <span
                                    className="bg-emerald-700 dark:bg-emerald-500"
                                    style={{
                                        width: `${(direction.fixed / maxDirectionTotal) * 100}%`,
                                    }}
                                />
                                <span
                                    className="bg-chart-1"
                                    style={{
                                        width: `${(direction.contracted / maxDirectionTotal) * 100}%`,
                                    }}
                                />
                            </span>
                            <span className="col-span-2 col-start-1 row-start-3 flex gap-4 text-xs text-muted-foreground sm:col-span-1 sm:col-start-1 sm:row-start-2">
                                <span>
                                    Fijos {countFormat.format(direction.fixed)}
                                </span>
                                <span>
                                    Contratados{' '}
                                    {countFormat.format(direction.contracted)}
                                </span>
                            </span>
                            <span className="col-start-2 row-start-1 shrink-0 text-sm font-semibold tabular-nums sm:col-start-3">
                                {countFormat.format(direction.total)}
                            </span>
                        </button>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-2">
                                <span className="size-2.5 rounded-sm bg-emerald-700 dark:bg-emerald-500" />
                                Fijos
                            </span>
                            <span className="inline-flex items-center gap-2">
                                <span className="size-2.5 rounded-sm bg-chart-1" />
                                Contratados
                            </span>
                        </div>
                        {people.unassignedTotal > 0 && (
                            <Link
                                href={directoryHref({
                                    scope: 'active',
                                    location_unconfirmed: '1',
                                })}
                                className="rounded-sm text-sm font-medium text-amber-800 underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-amber-300"
                            >
                                Sin dirección confirmada ·{' '}
                                {countFormat.format(people.unassignedTotal)} ·
                                Revisar
                            </Link>
                        )}
                    </div>
                </CardContent>
            </Card>

            <Sheet open={directionsOpen} onOpenChange={setDirectionsOpen}>
                <SheetContent
                    side="right"
                    closeLabel="Cerrar detalle de direcciones"
                    className="w-full gap-0 p-0 sm:max-w-3xl"
                >
                    <SheetHeader className="border-b pr-12">
                        <SheetTitle>
                            Personal por dirección y dependencia
                        </SheetTitle>
                        <SheetDescription>
                            Totales únicos. Expande una fila para consultar el
                            personal directo y sus niveles inferiores.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="min-h-0 flex-1 overflow-y-auto px-4 py-3 sm:px-6">
                        <div className="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-2">
                                <span className="size-2.5 rounded-sm bg-emerald-700 dark:bg-emerald-500" />
                                Fijos
                            </span>
                            <span className="inline-flex items-center gap-2">
                                <span className="size-2.5 rounded-sm bg-chart-1" />
                                Contratados
                            </span>
                        </div>
                        <div
                            key={selectedDirection ?? 'all'}
                            className="grid divide-y"
                        >
                            {people.directions.map((direction) => (
                                <DirectionTreeRow
                                    key={direction.key}
                                    node={direction}
                                    depth={0}
                                    directionCode={
                                        direction.code ?? direction.key
                                    }
                                    scale={maxDirectionTotal}
                                    initiallyExpanded={
                                        direction.code === selectedDirection
                                    }
                                    directLabel="Personal directo en esta dirección"
                                />
                            ))}
                        </div>
                    </div>
                </SheetContent>
            </Sheet>

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-sm">
                        <Clock3 className="size-4 text-primary" />
                        Antigüedad del personal activo
                    </CardTitle>
                    <CardDescription>
                        Años completos desde la fecha de ingreso institucional
                        registrada en SIGA
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-5 pt-0 xl:grid-cols-[0.9fr_1.1fr]">
                    <TenureDistribution people={people} />
                    <TenureTable people={people} />
                </CardContent>
            </Card>
        </>
    );
}

function DirectionTreeRow({
    node,
    depth,
    directionCode,
    scale,
    initiallyExpanded = false,
    directLabel,
}: {
    node: DirectionNode;
    depth: number;
    directionCode: string;
    scale: number;
    initiallyExpanded?: boolean;
    directLabel: string;
}) {
    const [expanded, setExpanded] = useState(initiallyExpanded);
    const directTotal = node.directFixed + node.directContracted;
    const hasDetails = directTotal > 0 || node.children.length > 0;
    const href = node.code
        ? depth === 0
            ? directoryHref({
                  scope: 'active',
                  location_direction: node.code,
              })
            : directoryHref({
                  scope: 'active',
                  location_direction: directionCode,
                  location_node: node.code,
              })
        : null;
    const directHref = node.code
        ? directoryHref({
              scope: 'active',
              location_direction: directionCode,
              location_node: node.code,
              location_direct: '1',
          })
        : null;

    return (
        <div className="grid gap-1 py-2 first:pt-0 last:pb-0">
            <div
                className="grid gap-2"
                style={{ paddingLeft: `${depth * 1.25}rem` }}
            >
                <div className="flex min-w-0 items-center gap-2">
                    {hasDetails ? (
                        <button
                            type="button"
                            aria-label={`${expanded ? 'Contraer' : 'Expandir'} ${node.name}`}
                            aria-expanded={expanded}
                            onClick={() => setExpanded(!expanded)}
                            className="rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            {expanded ? (
                                <ChevronDown className="size-4" />
                            ) : (
                                <ChevronRight className="size-4" />
                            )}
                        </button>
                    ) : (
                        <span className="size-4" aria-hidden="true" />
                    )}
                    {href ? (
                        <Link
                            href={href}
                            className="min-w-0 flex-1 truncate text-sm font-medium hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            {formatSigaText(node.name)}
                        </Link>
                    ) : (
                        <span className="min-w-0 flex-1 truncate text-sm font-medium">
                            {formatSigaText(node.name)}
                        </span>
                    )}
                    <span className="shrink-0 font-semibold tabular-nums">
                        {countFormat.format(node.total)}
                    </span>
                </div>
                <div
                    className="ml-6 flex h-2 overflow-hidden rounded-full bg-muted"
                    role="img"
                    aria-label={`${countFormat.format(node.fixed)} fijas y ${countFormat.format(node.contracted)} contratadas`}
                >
                    <span
                        className="bg-emerald-700 dark:bg-emerald-500"
                        style={{
                            width: `${(node.fixed / Math.max(scale, 1)) * 100}%`,
                        }}
                    />
                    <span
                        className="bg-chart-1"
                        style={{
                            width: `${(node.contracted / Math.max(scale, 1)) * 100}%`,
                        }}
                    />
                </div>
                <StaffCounts
                    fixed={node.fixed}
                    contracted={node.contracted}
                    filters={
                        node.code
                            ? depth === 0
                                ? {
                                      scope: 'active',
                                      location_direction: node.code,
                                  }
                                : {
                                      scope: 'active',
                                      location_direction: directionCode,
                                      location_node: node.code,
                                  }
                            : null
                    }
                />
            </div>
            {expanded && (
                <div className="grid gap-1">
                    {directTotal > 0 && (
                        <div
                            className="flex items-center gap-2 py-1 text-xs text-muted-foreground"
                            style={{
                                paddingLeft: `${(depth + 1) * 1.25}rem`,
                            }}
                        >
                            <span className="size-4" aria-hidden="true" />
                            {directHref ? (
                                <Link
                                    href={directHref}
                                    className="min-w-0 flex-1 truncate hover:text-primary"
                                >
                                    {directLabel}
                                </Link>
                            ) : (
                                <span className="min-w-0 flex-1 truncate">
                                    {directLabel}
                                </span>
                            )}
                            <span className="sr-only">
                                {countFormat.format(directTotal)} personas
                            </span>
                        </div>
                    )}
                    {directTotal > 0 && (
                        <div
                            style={{
                                paddingLeft: `${(depth + 1) * 1.25}rem`,
                            }}
                        >
                            <StaffCounts
                                fixed={node.directFixed}
                                contracted={node.directContracted}
                                filters={
                                    node.code
                                        ? {
                                              scope: 'active',
                                              location_direction: directionCode,
                                              location_node: node.code,
                                              location_direct: '1',
                                          }
                                        : null
                                }
                            />
                        </div>
                    )}
                    {node.children.map((child) => (
                        <DirectionTreeRow
                            key={child.key}
                            node={child}
                            depth={depth + 1}
                            directionCode={directionCode}
                            scale={Math.max(
                                ...node.children.map((item) => item.total),
                                1,
                            )}
                            directLabel={`Personal en ${child.name}`}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function TenureDistribution({ people }: { people: PeopleDashboard }) {
    const maximum = Math.max(
        ...people.tenureRanges.map((range) => range.count),
        1,
    );
    const datedTotal = people.tenureRanges.reduce(
        (total, range) => total + range.count,
        0,
    );

    return (
        <div className="grid content-start gap-3 rounded-lg border p-3">
            <div className="flex items-baseline justify-between gap-3">
                <p className="text-sm font-medium">
                    Distribución por antigüedad
                </p>
                <p className="text-xs text-muted-foreground">
                    {countFormat.format(datedTotal)} con fecha
                </p>
            </div>
            {people.tenureRanges.map((range) => (
                <div
                    key={range.key}
                    className="grid grid-cols-[5rem_1fr_auto] items-center gap-3"
                >
                    <span className="text-xs text-muted-foreground">
                        {range.label}
                    </span>
                    <span
                        className="h-2 overflow-hidden rounded-full bg-muted"
                        role="img"
                        aria-label={`${range.label}: ${countFormat.format(range.count)} personas`}
                    >
                        <span
                            className="block h-full rounded-full bg-primary"
                            style={{
                                width: `${(range.count / maximum) * 100}%`,
                            }}
                        />
                    </span>
                    <span className="min-w-8 text-right text-sm font-medium tabular-nums">
                        {countFormat.format(range.count)}
                    </span>
                </div>
            ))}
            {people.hireDateMissingTotal > 0 && (
                <p className="border-t pt-2 text-xs text-muted-foreground">
                    Fecha no informada ·{' '}
                    {countFormat.format(people.hireDateMissingTotal)}
                </p>
            )}
        </div>
    );
}

function TenureTable({ people }: { people: PeopleDashboard }) {
    const [order, setOrder] = useState<'oldest' | 'newest'>('oldest');
    const rows = people[order];

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant={order === 'oldest' ? 'secondary' : 'ghost'}
                        onClick={() => setOrder('oldest')}
                    >
                        Mayor antigüedad
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={order === 'newest' ? 'secondary' : 'ghost'}
                        onClick={() => setOrder('newest')}
                    >
                        Ingresos recientes
                    </Button>
                </div>
                <Badge variant="outline">
                    {countFormat.format(rows.length)} personas
                </Badge>
            </div>
            <div className="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Persona</TableHead>
                            <TableHead>Unidad de adscripción</TableHead>
                            <TableHead>Ingreso</TableHead>
                            <TableHead className="text-right">
                                Antigüedad
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((employee) => (
                            <TableRow key={employee.id}>
                                <TableCell className="min-w-48 font-medium">
                                    <Link
                                        href={employeeHref(employee.id)}
                                        className="rounded-sm hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        {employee.name}
                                    </Link>
                                </TableCell>
                                <TableCell className="min-w-48 text-muted-foreground">
                                    {employee.unit
                                        ? formatSigaText(employee.unit)
                                        : 'No informada'}
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-muted-foreground">
                                    {shortDate.format(
                                        new Date(
                                            `${employee.hireDate}T00:00:00Z`,
                                        ),
                                    )}
                                </TableCell>
                                <TableCell className="text-right font-medium tabular-nums">
                                    {tenure(employee.hireDate)}
                                </TableCell>
                            </TableRow>
                        ))}
                        {rows.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={4}
                                    className="py-8 text-center text-muted-foreground"
                                >
                                    No hay fechas de ingreso para mostrar.
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}

function tenure(hireDate: string): string {
    const start = new Date(`${hireDate}T00:00:00Z`);
    const now = new Date();
    let years = now.getUTCFullYear() - start.getUTCFullYear();
    const anniversary = new Date(
        Date.UTC(now.getUTCFullYear(), start.getUTCMonth(), start.getUTCDate()),
    );

    if (anniversary > now) {
        years--;
    }

    return years < 1
        ? 'Menos de 1 año'
        : `${countFormat.format(years)} ${years === 1 ? 'año' : 'años'}`;
}

function PayrollMonthSelect({
    payroll,
    months,
}: {
    payroll: PayrollDashboard;
    months: string[];
}) {
    return (
        <div className="grid min-w-44 gap-1.5">
            <label
                htmlFor="payroll-month"
                className="text-xs font-medium text-muted-foreground"
            >
                Mes analizado
            </label>
            <Select
                value={payroll.month}
                onValueChange={(month) =>
                    router.get(
                        dashboard().url,
                        { view: 'payroll', month },
                        { preserveScroll: true, only: ['payrollDashboard'] },
                    )
                }
            >
                <SelectTrigger
                    id="payroll-month"
                    aria-label="Mes analizado"
                    className="h-9 w-full"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {months.map((month) => (
                        <SelectItem key={month} value={month}>
                            {formatMonth(month)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function PayrollView({ payroll }: { payroll: PayrollDashboard }) {
    const monthLabel = formatMonth(payroll.month);
    const maximumTypeTotal = Math.max(
        ...payroll.types.map((type) => type.net),
        1,
    );

    return (
        <>
            <section className="grid gap-3 sm:grid-cols-3">
                <Card>
                    <CardContent className="grid gap-1 p-4">
                        <p className="text-xs text-muted-foreground">
                            Neto autorizado registrado
                        </p>
                        <p className="text-2xl font-semibold break-words tabular-nums">
                            {formatAmount(payroll.summary.net)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {monthLabel}
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="grid gap-1 p-4">
                        <p className="text-xs text-muted-foreground">
                            Recibos autorizados
                        </p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {countFormat.format(payroll.summary.receiptCount)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Estado registrado en SIGA
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="grid gap-1 p-4">
                        <p className="text-xs text-muted-foreground">
                            Corridas de nómina
                        </p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {countFormat.format(payroll.summary.payrollCount)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Con recibos autorizados
                        </p>
                    </CardContent>
                </Card>
            </section>

            <section className="grid gap-3 xl:grid-cols-[1.25fr_0.75fr]">
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm">
                            Evolución del neto autorizado
                        </CardTitle>
                        <CardDescription>
                            Neto mensual por fecha registrada en SIGA · Bs.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="pt-0">
                        <MonthlyChart
                            data={payroll.monthly}
                            selectedMonth={payroll.month}
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm">
                            Neto autorizado por tipo de nómina
                        </CardTitle>
                        <CardDescription>
                            Ocho tipos con mayor importe en {monthLabel}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 pt-0">
                        <div className="grid gap-3">
                            {payroll.types.map((item) => (
                                <div
                                    key={item.code}
                                    className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1"
                                >
                                    <span className="truncate text-xs font-medium">
                                        {formatSigaText(item.name)}
                                    </span>
                                    <span className="text-right text-xs font-medium tabular-nums">
                                        {formatAmount(item.net)}
                                    </span>
                                    <span
                                        className="col-span-2 h-1.5 overflow-hidden rounded-full bg-muted"
                                        role="img"
                                        aria-label={`${formatSigaText(item.name)}: ${formatAmount(item.net)}`}
                                    >
                                        <span
                                            className="block h-full rounded-full bg-primary"
                                            style={{
                                                width: `${(item.net / maximumTypeTotal) * 100}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="col-span-2 text-[11px] text-muted-foreground">
                                        {countFormat.format(item.receiptCount)}{' '}
                                        recibos
                                        {' · '}código {item.code}
                                    </span>
                                </div>
                            ))}
                            {payroll.types.length === 0 && (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No hay tipos de nómina autorizados en este
                                    período.
                                </p>
                            )}
                        </div>
                        <p className="border-t pt-3 text-xs leading-5 text-muted-foreground">
                            Los importes reflejan recibos autorizados. SIGA no
                            confirma aquí que el pago se haya ejecutado.
                        </p>
                    </CardContent>
                </Card>
            </section>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-sm">
                        <ReceiptText className="size-4 text-primary" />
                        Corridas con mayor neto autorizado
                    </CardTitle>
                    <CardDescription>
                        Diez corridas con mayor neto autorizado en {monthLabel}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nómina / corrida</TableHead>
                                    <TableHead>
                                        Fecha registrada en SIGA
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Recibos
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Neto autorizado
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {payroll.topPayrolls.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="min-w-48">
                                            <span className="block font-medium">
                                                {formatSigaText(item.name)}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                Código {item.code} · Corrida{' '}
                                                {item.id}
                                            </span>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap text-muted-foreground">
                                            {shortDate.format(
                                                new Date(
                                                    `${item.paymentDate}T00:00:00Z`,
                                                ),
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {countFormat.format(
                                                item.receiptCount,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-medium whitespace-nowrap tabular-nums">
                                            {formatAmount(item.net)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {payroll.topPayrolls.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No hay corridas autorizadas para
                                            este período.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </div>
                    <p className="mt-3 text-xs leading-5 text-muted-foreground">
                        Los valores describen autorización registrada; no
                        acreditan ejecución del pago.
                    </p>
                </CardContent>
            </Card>
        </>
    );
}

function MonthlyChart({
    data,
    selectedMonth,
}: {
    data: PayrollDashboard['monthly'];
    selectedMonth: string;
}) {
    const maximum = Math.max(...data.map((month) => month.net), 1);
    const plotTop = 12;
    const plotBottom = 174;
    const plotHeight = plotBottom - plotTop;
    const plotLeft = 54;
    const plotRight = 790;
    const slot = (plotRight - plotLeft) / data.length;
    const ticks = [maximum, maximum / 2, 0];

    return (
        <div className="grid gap-2">
            <svg
                viewBox="0 0 810 220"
                role="img"
                aria-label={`Neto autorizado mensual durante doce meses hasta ${formatMonth(selectedMonth)}`}
                className="h-auto max-h-72 w-full"
            >
                {ticks.map((tick, index) => {
                    const y = plotBottom - (tick / maximum) * plotHeight;

                    return (
                        <g key={index}>
                            <line
                                x1={plotLeft}
                                y1={y}
                                x2={plotRight}
                                y2={y}
                                className="stroke-border"
                                strokeDasharray={
                                    index === ticks.length - 1
                                        ? undefined
                                        : '3 5'
                                }
                            />
                            <text
                                x={plotLeft - 7}
                                y={y + 4}
                                textAnchor="end"
                                className="fill-muted-foreground"
                                fontSize="10"
                            >
                                {new Intl.NumberFormat('es-VE', {
                                    notation: 'compact',
                                    maximumFractionDigits: 0,
                                }).format(tick)}
                            </text>
                        </g>
                    );
                })}
                {data.map((month, index) => {
                    const width = Math.min(34, slot * 0.6);
                    const height = Math.max(
                        (month.net / maximum) * plotHeight,
                        month.net > 0 ? 2 : 0,
                    );
                    const x = plotLeft + slot * index + (slot - width) / 2;
                    const isSelected = month.key === selectedMonth;

                    return (
                        <g key={month.key}>
                            <title>{`${formatMonth(month.key)}: ${formatAmount(month.net)}`}</title>
                            <rect
                                x={x}
                                y={plotBottom - height}
                                width={width}
                                height={height}
                                rx="4"
                                className={
                                    isSelected
                                        ? 'fill-primary'
                                        : 'fill-primary/40'
                                }
                            />
                            <text
                                x={x + width / 2}
                                y="198"
                                textAnchor="middle"
                                className={
                                    isSelected
                                        ? 'fill-foreground'
                                        : 'fill-muted-foreground'
                                }
                                fontWeight={isSelected ? 600 : 400}
                                fontSize="10"
                            >
                                {month.label}
                            </text>
                        </g>
                    );
                })}
            </svg>
            <ul className="sr-only" aria-label="Importes mensuales del gráfico">
                {data.map((month) => (
                    <li key={month.key}>
                        {formatMonth(month.key)}: {formatAmount(month.net)}
                    </li>
                ))}
            </ul>
            <p className="text-right text-[11px] text-muted-foreground">
                Montos expresados en bolívares · SIGA
            </p>
        </div>
    );
}
