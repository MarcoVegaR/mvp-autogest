import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    Filter,
    Layers3,
    ListChecks,
    TriangleAlert,
} from 'lucide-react';
import { PageHeader } from '@/components/system/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { LaravelPagination } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import {
    incidents as incidentRoute,
    index,
} from '@/routes/system/payroll-sync';
import type { PaginatedData } from '@/types';
import {
    IncidentDetail,
    IncidentEmployeeName,
    incidentReference,
    IncidentStatus,
} from './incident-detail';
import type { Incident } from './incident-detail';
import { names, syncDate, syncNumber } from './sync';
import type { Dataset } from './sync';

const causes: Record<string, string> = {
    employee_identity_conflict: 'Conflicto de identidad en la ficha',
    employee_identity_incomplete: 'Identificación de la ficha incompleta',
    employee_primary_position_ambiguous:
        'La ficha tiene más de un puesto principal',
    employee_absence_unconfirmed:
        'Ficha ausente en SIGA; situación por confirmar',
    document_identity_conflict: 'Conflicto de titularidad',
    document_employee_pending:
        'Titular pendiente de confirmar con la carga de Empleados',
    document_orphan_details: 'Detalle sin encabezado en SIGA',
    document_entity_conflict: 'Ente fuera del alcance',
    document_scope_conflict: 'Documento fuera del alcance de la carga',
    receipt_invalid_header: 'Encabezado de recibo incompleto o inválido',
    receipt_item_count: 'La cantidad de conceptos no coincide',
    receipt_detail_parent_conflict:
        'Los conceptos no corresponden al encabezado',
    receipt_item_order: 'Orden de conceptos inválido',
    receipt_employer_contribution_mismatch:
        'El aporte patronal no coincide con el detalle',
    receipt_amount_mismatch:
        'Los importes entre encabezado y conceptos no coinciden',
    receipt_net_mismatch: 'El neto del recibo no concilia',
    arc_month_count_or_status: 'Cantidad de meses o estado del AR-C inválido',
    arc_month_conflict: 'Mes de AR-C inválido, repetido o de otro titular',
    arc_receipt_count: 'La cantidad de recibos del AR-C no coincide',
    arc_amount_mismatch: 'El AR-C anual no concilia con su desglose mensual',
    sync_failed: 'Falló la carga del conjunto',
};

const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-[3px] focus-visible:ring-ring/50';

type Props = {
    incidents: PaginatedData<Incident>;
    filters: { dataset?: Dataset; resolution?: 'open' | 'resolved' };
    canRun: boolean;
    summary: {
        open: number;
        causes: number;
        lastApplied: string | null;
        lastAppliedDataset: Dataset | null;
        hasIncidents: boolean;
    };
};

export default function PayrollSyncIncidents({
    incidents,
    filters,
    canRun,
    summary,
}: Props) {
    const breadcrumbs = [
        ...(canRun
            ? [{ title: 'Sincronización SIGA', href: index.url() }]
            : []),
        { title: 'Incidencias SIGA', href: incidentRoute.url() },
    ];
    const scope = filters.dataset
        ? names[filters.dataset]
        : 'Todos los conjuntos';
    const resolution =
        filters.resolution === 'open'
            ? 'Abiertas'
            : filters.resolution === 'resolved'
              ? 'Resueltas'
              : 'Todos los estados';
    const lastApplied = summary.lastApplied;
    const cards = [
        {
            label: 'Incidencias abiertas',
            value: syncNumber.format(summary.open),
            context: scope,
            icon: TriangleAlert,
        },
        {
            label: 'Causas detectadas',
            value: syncNumber.format(summary.causes),
            context: `${scope} · ${resolution}`,
            icon: Layers3,
        },
        {
            label: 'Última sincronización válida',
            value: lastApplied ? (
                <time dateTime={lastApplied}>
                    {syncDate.format(new Date(lastApplied))}
                </time>
            ) : (
                'Sin cargas válidas'
            ),
            context:
                !filters.dataset && summary.lastAppliedDataset
                    ? `${scope} · ${names[summary.lastAppliedDataset]}`
                    : scope,
            icon: CalendarDays,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Incidencias SIGA" />
            <div className="mx-auto w-full max-w-7xl space-y-5 px-4 py-5 sm:px-6 sm:py-6">
                <PageHeader
                    icon={ListChecks}
                    title="Incidencias SIGA"
                    description="Consulta las causas registradas por conjunto. Si una incidencia persiste, se conserva como un solo caso."
                    actions={
                        canRun && (
                            <Button asChild variant="outline">
                                <Link href={index.url()}>
                                    <ArrowLeft aria-hidden="true" />
                                    Volver a sincronización
                                </Link>
                            </Button>
                        )
                    }
                />
                <section
                    aria-label="Resumen de incidencias"
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                >
                    {cards.map(({ label, value, context, icon: Icon }) => (
                        <Card
                            key={label}
                            className="flex-row items-center gap-3 border-primary/15 bg-primary/5 px-4 py-3"
                        >
                            <span className="grid size-10 shrink-0 place-items-center rounded-full bg-primary/10 text-primary">
                                <Icon aria-hidden="true" className="size-5" />
                            </span>
                            <div className="min-w-0 space-y-0.5">
                                <p className="text-sm font-medium">{label}</p>
                                <p className="text-lg leading-snug font-semibold tabular-nums">
                                    {value}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {context}
                                </p>
                            </div>
                        </Card>
                    ))}
                </section>
                <Form
                    key={JSON.stringify(filters)}
                    action={incidentRoute.url()}
                    method="get"
                    className="flex flex-wrap items-end gap-3 rounded-xl border bg-card px-4 py-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="flex h-9 items-center gap-2 text-sm font-semibold sm:mr-1 sm:border-r sm:pr-4">
                                <Filter
                                    aria-hidden="true"
                                    className="size-4 text-primary"
                                />
                                Filtros
                            </div>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Conjunto
                                <select
                                    name="dataset"
                                    defaultValue={filters.dataset ?? ''}
                                    className={selectClass}
                                >
                                    <option value="">Todos</option>
                                    {Object.entries(names).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Estado de la incidencia
                                <select
                                    name="resolution"
                                    defaultValue={filters.resolution ?? ''}
                                    className={selectClass}
                                >
                                    <option value="">Todas</option>
                                    <option value="open">Abiertas</option>
                                    <option value="resolved">Resueltas</option>
                                </select>
                            </label>
                            <Button type="submit" disabled={processing}>
                                {processing
                                    ? 'Aplicando filtros…'
                                    : 'Aplicar filtros'}
                            </Button>
                            {(filters.dataset || filters.resolution) && (
                                <Button asChild variant="ghost">
                                    <Link href={incidentRoute.url()}>
                                        Limpiar filtros
                                    </Link>
                                </Button>
                            )}
                            {(errors.dataset || errors.resolution) && (
                                <p
                                    role="alert"
                                    className="basis-full text-sm text-destructive"
                                >
                                    {errors.dataset || errors.resolution}
                                </p>
                            )}
                        </>
                    )}
                </Form>
                <Card className="gap-0 overflow-hidden py-0">
                    <h2
                        id="incident-list"
                        className="border-b px-4 py-3 text-base font-semibold"
                    >
                        Incidencias ({syncNumber.format(incidents.total)})
                    </h2>
                    {incidents.data.length === 0 ? (
                        <EmptyState
                            icon={ListChecks}
                            title={
                                incidents.total > 0
                                    ? 'No hay incidencias en esta página'
                                    : summary.hasIncidents
                                      ? 'No hay incidencias para estos filtros'
                                      : 'Aún no hay incidencias registradas'
                            }
                            action={
                                incidents.total > 0 ? (
                                    <Button asChild variant="outline">
                                        <Link
                                            href={incidentRoute.url({
                                                query: filters,
                                            })}
                                        >
                                            Volver a la primera página
                                        </Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <>
                            <div
                                role="region"
                                aria-labelledby="incident-list"
                                tabIndex={0}
                                className="overflow-x-auto focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                            >
                                <div className="min-w-[50rem]">
                                    <Table>
                                        <TableHeader className="bg-primary/5">
                                            <TableRow>
                                                <TableHead>Detectada</TableHead>
                                                <TableHead>Conjunto</TableHead>
                                                <TableHead className="w-[34%]">
                                                    Causa
                                                </TableHead>
                                                <TableHead className="w-[27%]">
                                                    Registro afectado
                                                </TableHead>
                                                <TableHead>Estado</TableHead>
                                                <TableHead className="text-center">
                                                    Acciones
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {incidents.data.map((incident) => (
                                                <TableRow key={incident.id}>
                                                    <TableCell className="font-medium whitespace-nowrap tabular-nums">
                                                        <time
                                                            dateTime={
                                                                incident.detectedAt
                                                            }
                                                        >
                                                            {syncDate.format(
                                                                new Date(
                                                                    incident.detectedAt,
                                                                ),
                                                            )}
                                                        </time>
                                                        <p className="text-xs text-muted-foreground">
                                                            Carga #
                                                            {incident.runId}
                                                        </p>
                                                    </TableCell>
                                                    <TableCell>
                                                        {
                                                            names[
                                                                incident.dataset
                                                            ]
                                                        }
                                                    </TableCell>
                                                    <TableCell className="min-w-48 wrap-anywhere whitespace-normal">
                                                        {causes[
                                                            incident.code
                                                        ] ?? incident.code}
                                                    </TableCell>
                                                    <TableCell className="min-w-40 wrap-anywhere whitespace-normal">
                                                        {incident.employeeName && (
                                                            <p className="font-medium">
                                                                <IncidentEmployeeName
                                                                    name={
                                                                        incident.employeeName
                                                                    }
                                                                />
                                                            </p>
                                                        )}
                                                        <p
                                                            className={
                                                                incident.employeeName
                                                                    ? 'text-xs text-muted-foreground tabular-nums'
                                                                    : 'tabular-nums'
                                                            }
                                                        >
                                                            {incidentReference(
                                                                incident,
                                                            ) || '—'}
                                                        </p>
                                                    </TableCell>
                                                    <TableCell>
                                                        <IncidentStatus
                                                            resolvedAt={
                                                                incident.resolvedAt
                                                            }
                                                        />
                                                        {incident.resolvedAt && (
                                                            <time
                                                                className="mt-1 block text-xs text-muted-foreground"
                                                                dateTime={
                                                                    incident.resolvedAt
                                                                }
                                                            >
                                                                {syncDate.format(
                                                                    new Date(
                                                                        incident.resolvedAt,
                                                                    ),
                                                                )}
                                                            </time>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <IncidentDetail
                                                            incident={incident}
                                                            cause={
                                                                causes[
                                                                    incident
                                                                        .code
                                                                ] ??
                                                                incident.code
                                                            }
                                                        />
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            </div>
                            <LaravelPagination
                                links={incidents.links}
                                from={incidents.from}
                                to={incidents.to}
                                total={incidents.total}
                                className="px-4 py-3"
                            />
                        </>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
