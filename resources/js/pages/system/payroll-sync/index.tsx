import { Head, Link, router, usePoll } from '@inertiajs/react';
import { CalendarDays, Info, RefreshCw, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/components/system/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { incidents, index, store } from '@/routes/system/payroll-sync';
import {
    datasetIcons,
    metrics,
    names,
    reasons,
    syncDate,
    syncNumber,
} from './sync';
import type { Dataset, SyncOperation, SyncRun } from './sync';
import { SyncHistory } from './sync-history';
import { SyncProgress } from './sync-progress';
import { SyncResultBadge } from './sync-result-badge';

type DatasetSummary = {
    dataset: Dataset;
    enabled: boolean;
    lastApplied: string | null;
};

function notifyResult(runs: SyncRun[]) {
    if (runs.some(({ status }) => status === 'failed')) {
        toast.error(
            'No se pudo completar la sincronización. Revisa el resultado por conjunto.',
        );
    } else if (runs.every(({ status }) => status === 'skipped')) {
        toast.info('Sincronización omitida.');
    } else if (
        runs.some(
            ({ status, counts }) => status !== 'applied' || counts?.pending,
        )
    ) {
        toast.warning(
            'Sincronización finalizada con conjuntos omitidos o pendientes.',
        );
    } else if (runs.some(({ counts }) => counts?.incidents)) {
        toast.warning('Sincronización completada con incidencias.');
    } else {
        toast.success('Sincronización completada correctamente.');
    }
}

type Props = {
    datasets: DatasetSummary[];
    operations: SyncOperation[];
    selectedOperation: string | null;
    canViewIncidents: boolean;
};

function SyncDatasetCard({
    summary,
    latestAttempt,
    latestValid,
    submitting,
    blocked,
    onSync,
}: {
    summary: DatasetSummary;
    latestAttempt?: SyncRun;
    latestValid?: SyncRun;
    submitting: Dataset | 'all' | null;
    blocked: boolean;
    onSync: (dataset: Dataset) => void;
}) {
    const { dataset, enabled, lastApplied } = summary;
    const Icon = datasetIcons[dataset];
    const failureCode = enabled ? latestAttempt?.failureCode : 'disabled';
    const note = failureCode
        ? (reasons[failureCode] ?? `Motivo: ${failureCode}`)
        : !lastApplied && !latestAttempt
          ? 'Aún no hay cargas válidas para este conjunto.'
          : null;

    const counts = metrics
        .filter(([key]) => key !== 'pending' && key !== 'held')
        .flatMap(([key, label]) => {
            const count = latestValid?.counts?.[key];

            return typeof count === 'number' ? [{ key, label, count }] : [];
        });

    return (
        <Card className="gap-0 py-0">
            <CardHeader className="flex min-h-14 flex-row flex-wrap items-center justify-between gap-2 rounded-t-xl border-b border-primary/10 bg-primary/5 px-4 py-2.5">
                <CardTitle className="flex items-center gap-2">
                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <Icon aria-hidden="true" className="size-4" />
                    </span>
                    <h2 className="text-base">{names[dataset]}</h2>
                </CardTitle>
                <SyncResultBadge
                    run={latestAttempt}
                    enabled={enabled}
                    hasValidLoad={Boolean(lastApplied)}
                />
            </CardHeader>
            <CardContent className="flex flex-1 flex-col gap-3 px-4 pt-3.5 pb-3">
                <div className="space-y-1">
                    <p className="text-xs font-medium text-muted-foreground">
                        Última sincronización válida
                    </p>
                    {lastApplied ? (
                        <div className="flex items-center gap-2 text-sm font-medium tabular-nums">
                            <CalendarDays
                                aria-hidden="true"
                                className="size-4 text-muted-foreground"
                            />
                            <time dateTime={lastApplied}>
                                {syncDate.format(new Date(lastApplied))}
                            </time>
                        </div>
                    ) : (
                        <span className="text-sm text-muted-foreground">
                            <span aria-hidden="true">—</span>
                            <span className="sr-only">Sin cargas válidas</span>
                        </span>
                    )}
                </div>
                {note && (
                    <p className="flex items-start gap-2 rounded-md border bg-muted/60 px-2.5 py-2 text-xs text-muted-foreground">
                        <Info
                            aria-hidden="true"
                            className="mt-px size-3.5 shrink-0"
                        />
                        {note}
                    </p>
                )}
                {counts.length > 0 && (dataset === 'employees' || !note) && (
                    <dl
                        aria-label="Métricas de la última sincronización válida"
                        className="grid grid-cols-[repeat(auto-fit,minmax(3.25rem,1fr))] gap-y-2 rounded-md bg-muted/45 px-1 py-2.5 text-center"
                    >
                        {counts.map(({ key, label, count }) => (
                            <div
                                key={key}
                                className="flex flex-col items-center gap-0.5 border-l border-border/70 px-1 first:border-0"
                            >
                                <dt className="order-last text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd
                                    className={`text-sm font-semibold tabular-nums ${key === 'incidents' && count > 0 ? 'text-primary' : ''}`}
                                >
                                    {syncNumber.format(count)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
            </CardContent>
            <CardFooter className="px-4 pt-1 pb-4">
                <Button
                    variant="outline"
                    className="w-full border-primary/40 bg-primary/5 text-primary hover:bg-primary/10 hover:text-primary"
                    disabled={!enabled || blocked}
                    onClick={() => onSync(dataset)}
                >
                    <RefreshCw aria-hidden="true" />
                    {submitting === dataset
                        ? 'Solicitando…'
                        : `Sincronizar ${names[dataset]}`}
                </Button>
            </CardFooter>
        </Card>
    );
}

export default function PayrollSync({
    datasets,
    operations,
    selectedOperation,
    canViewIncidents,
}: Props) {
    const [submitting, setSubmitting] = useState<Dataset | 'all' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [statusUnavailable, setStatusUnavailable] = useState(false);
    const pollSucceeded = useRef(false);
    const submittingRequest = useRef(false);
    const awaitingResult = useRef<string | null>(null);
    const reportedResult = useRef<string | null>(null);
    usePoll(5000, {
        only: ['datasets', 'operations', 'canViewIncidents'],
        onStart: () => {
            pollSucceeded.current = false;
        },
        onSuccess: () => {
            pollSucceeded.current = true;
        },
        onFinish: (visit) => {
            if (!visit.cancelled && !visit.interrupted) {
                setStatusUnavailable(!pollSucceeded.current);
            }
        },
    });

    const runs = operations.flatMap((operation) => operation.runs);
    const activeOperation = operations.find((operation) =>
        operation.runs.some(
            (run) => run.status === 'running' && run.finishedAt === null,
        ),
    );
    const activeRun = activeOperation?.runs.find(
        (run) => run.status === 'running' && run.finishedAt === null,
    );
    const blocked =
        statusUnavailable ||
        submitting !== null ||
        runs.some(
            (run) =>
                run.finishedAt === null &&
                ['pending', 'running'].includes(run.status),
        );

    useEffect(() => {
        const selected = operations.find(({ id }) => id === selectedOperation);

        if (!selected || reportedResult.current === selected.id) {
            return;
        }

        if (selected.runs.some(({ finishedAt }) => finishedAt === null)) {
            awaitingResult.current = selected.id;
        } else if (awaitingResult.current === selected.id) {
            reportedResult.current = selected.id;
            notifyResult(selected.runs);
        }
    }, [operations, selectedOperation]);

    function start(dataset: Dataset | 'all') {
        if (blocked || submittingRequest.current) {
            return;
        }

        submittingRequest.current = true;
        setError(null);
        setSubmitting(dataset);
        router.post(
            store.url(),
            { dataset },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setError(
                        errors.dataset ?? 'No se pudo solicitar la carga.',
                    ),
                onSuccess: (page) => {
                    const { operations, selectedOperation } =
                        page.props as unknown as Props;
                    const selected = operations.find(
                        ({ id }) => id === selectedOperation,
                    );

                    if (
                        selected &&
                        selected.runs.every(
                            ({ finishedAt }) => finishedAt !== null,
                        )
                    ) {
                        reportedResult.current = selected.id;
                        notifyResult(selected.runs);
                    }
                },
                onFinish: () => {
                    submittingRequest.current = false;
                    setSubmitting(null);
                },
            },
        );
    }

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Sincronización SIGA', href: index.url() }]}
        >
            <Head title="Sincronización SIGA" />
            <div className="mx-auto w-full max-w-7xl space-y-6 px-4 py-5 sm:px-6 sm:py-6">
                <PageHeader
                    icon={RefreshCw}
                    title="Sincronización SIGA"
                    description="Actualiza y consulta la copia local de nómina de Chacao."
                    actions={
                        <>
                            {canViewIncidents && (
                                <Button asChild variant="outline">
                                    <Link href={incidents.url()}>
                                        <TriangleAlert aria-hidden="true" />
                                        Ver incidencias
                                    </Link>
                                </Button>
                            )}
                            <Button
                                disabled={
                                    blocked ||
                                    !datasets.some(({ enabled }) => enabled)
                                }
                                onClick={() => start('all')}
                            >
                                <RefreshCw aria-hidden="true" />
                                {submitting === 'all'
                                    ? 'Solicitando…'
                                    : 'Sincronizar todo'}
                            </Button>
                        </>
                    }
                />
                <Alert role="note" className="border-primary/10 bg-primary/6">
                    <CalendarDays aria-hidden="true" />
                    <AlertDescription className="text-foreground">
                        Ejecución automática programada: todos los días a la
                        1:00 a. m. (Caracas).
                    </AlertDescription>
                </Alert>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                {statusUnavailable && (
                    <Alert
                        role="status"
                        className="border-amber-500/30 bg-amber-500/5"
                    >
                        <TriangleAlert aria-hidden="true" />
                        <AlertDescription>
                            No se pudo actualizar el estado. Se muestra la
                            última información confirmada.
                        </AlertDescription>
                    </Alert>
                )}
                <section
                    aria-label="Conjuntos SIGA"
                    className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))] gap-4"
                >
                    {datasets.map((summary) => {
                        const attempts = runs.filter(
                            (run) => run.dataset === summary.dataset,
                        );
                        const latestAttempt =
                            attempts.find((run) => run.status === 'running') ??
                            attempts[0];
                        const latestValid = attempts.find(
                            (run) =>
                                run.status === 'applied' &&
                                run.finishedAt !== null &&
                                run.finishedAt === summary.lastApplied,
                        );

                        return (
                            <SyncDatasetCard
                                key={summary.dataset}
                                summary={summary}
                                latestAttempt={latestAttempt}
                                latestValid={latestValid}
                                submitting={submitting}
                                blocked={blocked}
                                onSync={start}
                            />
                        );
                    })}
                </section>
                {activeOperation && activeRun && (
                    <SyncProgress
                        key={activeOperation.id}
                        runs={activeOperation.runs}
                        active={activeRun}
                    />
                )}
                <SyncHistory
                    operations={operations}
                    selectedOperation={selectedOperation}
                    canViewIncidents={canViewIncidents}
                />
            </div>
        </AppLayout>
    );
}
