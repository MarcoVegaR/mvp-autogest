import { Link } from '@inertiajs/react';
import { CalendarDays, Clock3, TriangleAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { incidents } from '@/routes/system/payroll-sync';
import {
    datasetIcons,
    metrics,
    names,
    reasons,
    syncDate,
    syncNumber,
} from './sync';
import type { SyncOperation } from './sync';
import { SyncResultBadge } from './sync-result-badge';

export function SyncHistory({
    operations,
    selectedOperation,
    canViewIncidents,
}: {
    operations: SyncOperation[];
    selectedOperation: string | null;
    canViewIncidents: boolean;
}) {
    return (
        <section aria-labelledby="sync-history" className="space-y-3">
            <div className="flex items-start gap-3">
                <Clock3
                    aria-hidden="true"
                    className="mt-0.5 size-6 shrink-0 text-primary"
                />
                <div>
                    <h2
                        id="sync-history"
                        className="text-lg font-semibold tracking-tight"
                    >
                        Operaciones recientes
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Historial de ejecuciones de sincronización en SIGA.
                    </p>
                </div>
            </div>
            <Card className="gap-0 overflow-hidden py-0">
                {operations.length === 0 ? (
                    <EmptyState
                        icon={Clock3}
                        title="Todavía no se han solicitado cargas"
                    />
                ) : (
                    <div
                        role="region"
                        aria-label="Tabla de operaciones recientes"
                        tabIndex={0}
                        className="overflow-x-auto focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                    >
                        <div className="min-w-[54rem]">
                            <Table>
                                <TableHeader className="bg-primary/5">
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead scope="col">
                                            Fecha y hora
                                            <span className="sr-only">
                                                {' '}
                                                de solicitud
                                            </span>
                                        </TableHead>
                                        <TableHead scope="col">
                                            Conjunto
                                        </TableHead>
                                        <TableHead scope="col">
                                            Resultado
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="w-full"
                                        >
                                            Resumen
                                        </TableHead>
                                        <TableHead scope="col">
                                            Origen
                                        </TableHead>
                                        {canViewIncidents && (
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Acciones
                                            </TableHead>
                                        )}
                                    </TableRow>
                                </TableHeader>
                                {operations.map((operation) => (
                                    <TableBody
                                        key={operation.id}
                                        className="border-b last:border-b-0"
                                    >
                                        {operation.runs.map((run) => {
                                            const Icon =
                                                datasetIcons[run.dataset];
                                            const origin =
                                                operation.trigger ===
                                                'scheduled'
                                                    ? 'Programada'
                                                    : `Manual${operation.requestedBy ? ` · Usuario #${operation.requestedBy}` : ''}`;
                                            const summary = metrics
                                                .flatMap(([key, label]) => {
                                                    const count =
                                                        run.counts?.[key];

                                                    return typeof count ===
                                                        'number'
                                                        ? [
                                                              `${syncNumber.format(count)} ${label}`,
                                                          ]
                                                        : [];
                                                })
                                                .join(' · ');

                                            return (
                                                <TableRow
                                                    key={run.dataset}
                                                    className={
                                                        selectedOperation ===
                                                        operation.id
                                                            ? 'bg-primary/5'
                                                            : undefined
                                                    }
                                                >
                                                    <TableCell className="whitespace-nowrap tabular-nums">
                                                        <span className="flex items-center gap-2">
                                                            <CalendarDays
                                                                aria-hidden="true"
                                                                className="size-4 text-muted-foreground"
                                                            />
                                                            <time
                                                                dateTime={
                                                                    operation.requestedAt
                                                                }
                                                            >
                                                                {syncDate.format(
                                                                    new Date(
                                                                        operation.requestedAt,
                                                                    ),
                                                                )}
                                                            </time>
                                                        </span>
                                                    </TableCell>
                                                    <TableCell className="font-medium whitespace-nowrap">
                                                        <span className="flex items-center gap-2">
                                                            <Icon
                                                                aria-hidden="true"
                                                                className="size-4 text-primary"
                                                            />
                                                            {names[run.dataset]}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell>
                                                        <SyncResultBadge
                                                            run={run}
                                                        />
                                                    </TableCell>
                                                    <TableCell className="min-w-56 text-muted-foreground tabular-nums">
                                                        {run.failureCode && (
                                                            <p>
                                                                {reasons[
                                                                    run
                                                                        .failureCode
                                                                ] ??
                                                                    `Motivo: ${run.failureCode}`}
                                                            </p>
                                                        )}
                                                        {summary && (
                                                            <p>{summary}</p>
                                                        )}
                                                        {run.notVisibleToWorkers.map(
                                                            (payrollRun) => (
                                                                <p
                                                                    key={`${payrollRun.payroll_code}-${payrollRun.period}`}
                                                                    className="mt-1"
                                                                >
                                                                    Nómina{' '}
                                                                    {
                                                                        payrollRun.payroll_code
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        payrollRun.period
                                                                    }{' '}
                                                                    · Estado 2:{' '}
                                                                    {syncNumber.format(
                                                                        payrollRun.receipt_count,
                                                                    )}{' '}
                                                                    recibos no
                                                                    visibles
                                                                    para el
                                                                    trabajador
                                                                </p>
                                                            ),
                                                        )}
                                                        {run.backup && (
                                                            <p className="mt-1 break-all">
                                                                Respaldo:{' '}
                                                                {
                                                                    run.backup
                                                                        .reference
                                                                }
                                                                {' · corte '}
                                                                {syncDate.format(
                                                                    new Date(
                                                                        run
                                                                            .backup
                                                                            .cutoffAt,
                                                                    ),
                                                                )}
                                                            </p>
                                                        )}
                                                        {!run.failureCode &&
                                                            !summary &&
                                                            !run.backup &&
                                                            run
                                                                .notVisibleToWorkers
                                                                .length === 0 &&
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <span className="inline-flex rounded-full bg-muted px-2.5 py-1 text-xs font-medium whitespace-nowrap text-muted-foreground">
                                                            {origin}
                                                        </span>
                                                    </TableCell>
                                                    {canViewIncidents && (
                                                        <TableCell className="text-right">
                                                            {(Boolean(
                                                                run.counts
                                                                    ?.incidents,
                                                            ) ||
                                                                run.status ===
                                                                    'failed') && (
                                                                <Button
                                                                    asChild
                                                                    variant="outline"
                                                                    size="sm"
                                                                >
                                                                    <Link
                                                                        aria-label={`Ver incidencias de ${names[run.dataset]}`}
                                                                        href={incidents.url(
                                                                            {
                                                                                query: {
                                                                                    dataset:
                                                                                        run.dataset,
                                                                                },
                                                                            },
                                                                        )}
                                                                    >
                                                                        <TriangleAlert aria-hidden="true" />
                                                                        Ver
                                                                        incidencias
                                                                    </Link>
                                                                </Button>
                                                            )}
                                                        </TableCell>
                                                    )}
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                ))}
                            </Table>
                        </div>
                    </div>
                )}
            </Card>
        </section>
    );
}
