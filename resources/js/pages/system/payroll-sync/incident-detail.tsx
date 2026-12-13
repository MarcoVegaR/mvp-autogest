import { ClipboardList, Eye, Info, TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatSigaText } from '@/lib/siga-display';
import { names, reasons, syncDate } from './sync';
import type { Dataset } from './sync';

export type Incident = {
    id: number;
    runId: number;
    dataset: Dataset;
    code: string;
    reason: string | null;
    reference: {
        person_source_id?: string | null;
        receipt_source_id?: string | null;
        tax_year?: string | null;
    };
    employeeName: string | null;
    receiptContext: Partial<
        Record<
            | 'exercise'
            | 'payroll_code'
            | 'payroll_name'
            | 'period'
            | 'period_start'
            | 'period_end'
            | 'document_number'
            | 'payment_date',
            string
        >
    > | null;
    primaryPositions: {
        position_source_id?: string | null;
        position_code?: string | null;
        job_title?: string | null;
        organizational_unit_name?: string | null;
        first_assignment_date?: string | null;
        first_assignment_position_code?: string | null;
        is_original: boolean;
    }[];
    detectedAt: string;
    resolvedAt: string | null;
};

export function incidentReference(
    { reference }: Incident,
    includeSource = false,
) {
    const { person_source_id, receipt_source_id, tax_year } = reference;
    const source = includeSource ? ' SIGA' : '';

    return [
        person_source_id && `Ficha${source} ${person_source_id}`,
        receipt_source_id && `Recibo${source} ${receipt_source_id}`,
        tax_year && `Ejercicio ${tax_year}`,
    ]
        .filter(Boolean)
        .join(' · ');
}

export function IncidentEmployeeName({ name }: { name: string }) {
    return <span>{formatSigaText(name)}</span>;
}

export function IncidentStatus({ resolvedAt }: Pick<Incident, 'resolvedAt'>) {
    return (
        <Badge
            variant="outline"
            className={
                resolvedAt
                    ? 'rounded-full border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800/60 dark:bg-emerald-950/50 dark:text-emerald-200'
                    : 'rounded-full border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/50 dark:text-amber-200'
            }
        >
            {resolvedAt ? 'Resuelta' : 'Abierta'}
        </Badge>
    );
}

const receiptDate = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});

function formatReceiptDate(value?: string) {
    const timestamp = value ? Date.parse(value) : NaN;

    return Number.isFinite(timestamp) ? receiptDate.format(timestamp) : value;
}

function ReceiptDiagnosis({ incident }: { incident: Incident }) {
    const receipt = incident.receiptContext;
    const periodRange = [
        formatReceiptDate(receipt?.period_start),
        formatReceiptDate(receipt?.period_end),
    ]
        .filter(Boolean)
        .join(' – ');
    const periodLabel =
        receipt?.period_start && receipt.period_end
            ? 'Período comprendido'
            : receipt?.period_start
              ? 'Desde'
              : 'Hasta';
    const fields = [
        ['Ejercicio', receipt?.exercise],
        ['Período', receipt?.period],
        [periodLabel, periodRange],
        ['Documento', receipt?.document_number],
        ['Fecha de pago', formatReceiptDate(receipt?.payment_date)],
    ].filter(([, value]) => Boolean(value));
    const amountMismatch = [
        'receipt_employer_contribution_mismatch',
        'receipt_amount_mismatch',
        'receipt_net_mismatch',
    ].includes(incident.code);

    return (
        <>
            <section className="space-y-3">
                <h3 className="text-base font-semibold">Datos de nómina</h3>
                {receipt?.payroll_name ||
                receipt?.payroll_code ||
                fields.length > 0 ? (
                    <div className="rounded-lg border bg-muted/25 p-4">
                        {(receipt?.payroll_name || receipt?.payroll_code) && (
                            <div className="space-y-0.5 wrap-anywhere">
                                {receipt.payroll_name && (
                                    <p className="font-semibold">
                                        {formatSigaText(
                                            receipt.payroll_name,
                                            'sentence',
                                        )}
                                    </p>
                                )}
                                {receipt.payroll_code && (
                                    <p className="text-xs text-muted-foreground">
                                        Código de nómina:{' '}
                                        <span className="tabular-nums">
                                            {receipt.payroll_code}
                                        </span>
                                    </p>
                                )}
                            </div>
                        )}
                        {fields.length > 0 && (
                            <dl className="grid grid-cols-2 gap-x-3 gap-y-3 not-first:mt-3 not-first:border-t not-first:pt-3">
                                {fields.map(([label, value]) => (
                                    <div
                                        key={label}
                                        className="min-w-0 wrap-anywhere"
                                    >
                                        <dt className="text-xs text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="font-medium tabular-nums">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                ) : (
                    <p className="text-muted-foreground">
                        Datos de nómina no disponibles para esta incidencia.
                    </p>
                )}
            </section>
            {amountMismatch && (
                <section className="space-y-3">
                    <h3 className="text-base font-semibold">
                        Información de diagnóstico
                    </h3>
                    <Alert className="bg-muted/30">
                        <Info aria-hidden="true" />
                        <AlertTitle>
                            Importes de comparación no disponibles
                        </AlertTitle>
                        <AlertDescription>
                            {incident.code ===
                            'receipt_employer_contribution_mismatch'
                                ? 'Esta incidencia no conserva los importes utilizados en la validación del aporte patronal.'
                                : 'Esta incidencia no conserva los importes utilizados en la validación.'}
                        </AlertDescription>
                    </Alert>
                </section>
            )}
        </>
    );
}

function PrimaryPositions({
    positions,
}: {
    positions: Incident['primaryPositions'];
}) {
    return (
        <section className="space-y-3">
            <h3 className="text-base font-semibold">
                Puestos principales detectados ({positions.length})
            </h3>
            <p className="text-muted-foreground">
                Datos de la ficha actual del trabajador.
            </p>
            {positions.length === 0 && (
                <p className="text-muted-foreground">
                    No hay puestos principales disponibles en la ficha actual.
                </p>
            )}
            {positions.length > 1 &&
                !positions.some((position) => position.is_original) && (
                    <p className="text-muted-foreground">
                        Cargo original por confirmar.
                    </p>
                )}
            <ul className="space-y-2">
                {positions.map((position, index) => {
                    const code =
                        position.position_code ?? position.position_source_id;

                    return (
                        <li key={position.position_source_id ?? index}>
                            <Card className="gap-1.5 p-3 shadow-none">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Puesto {index + 1}
                                    </p>
                                    <Badge variant="outline">Principal</Badge>
                                    {position.is_original && (
                                        <Badge>Cargo original</Badge>
                                    )}
                                </div>
                                <p className="font-medium wrap-anywhere">
                                    {position.job_title
                                        ? formatSigaText(
                                              position.job_title,
                                              'sentence',
                                          )
                                        : 'Cargo no informado'}
                                </p>
                                {code && (
                                    <p className="text-xs text-muted-foreground">
                                        Código SIGA: {code}
                                    </p>
                                )}
                                {position.organizational_unit_name && (
                                    <p className="text-muted-foreground">
                                        {formatSigaText(
                                            position.organizational_unit_name,
                                        )}
                                    </p>
                                )}
                                {position.first_assignment_date && (
                                    <p className="text-xs text-muted-foreground">
                                        Primera asignación:{' '}
                                        {formatReceiptDate(
                                            position.first_assignment_date,
                                        )}{' '}
                                        · Puesto histórico:{' '}
                                        {
                                            position.first_assignment_position_code
                                        }
                                    </p>
                                )}
                            </Card>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

export function IncidentDetail({
    incident,
    cause,
}: {
    incident: Incident;
    cause: string;
}) {
    const reference = incidentReference(incident, true);

    return (
        <Sheet>
            <Tooltip>
                <TooltipTrigger asChild>
                    <SheetTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label="Ver detalle de incidencia"
                        >
                            <Eye aria-hidden="true" />
                        </Button>
                    </SheetTrigger>
                </TooltipTrigger>
                <TooltipContent>Ver detalle de incidencia</TooltipContent>
            </Tooltip>
            <SheetContent
                closeLabel="Cerrar detalle de incidencia"
                className="w-full gap-0 motion-reduce:animate-none sm:max-w-[600px]"
            >
                <SheetHeader className="shrink-0 flex-row items-center gap-3 border-b px-4 py-4 pr-12 sm:px-6 sm:pr-12">
                    <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                        <ClipboardList aria-hidden="true" className="size-5" />
                    </span>
                    <div>
                        <SheetTitle className="text-xl tracking-tight">
                            Detalle de incidencia
                        </SheetTitle>
                        <SheetDescription>
                            Diagnóstico de sincronización SIGA
                        </SheetDescription>
                    </div>
                </SheetHeader>
                <div className="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-4 py-5 text-sm sm:px-6">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0 wrap-anywhere">
                            <h3 className="text-lg leading-snug font-semibold">
                                {incident.employeeName ? (
                                    <IncidentEmployeeName
                                        name={incident.employeeName}
                                    />
                                ) : (
                                    reference || 'Sin referencia SIGA'
                                )}
                            </h3>
                            <p className="mt-0.5 text-muted-foreground">
                                {names[incident.dataset]}
                                {incident.employeeName &&
                                    reference &&
                                    ` · ${reference}`}
                            </p>
                        </div>
                        <IncidentStatus resolvedAt={incident.resolvedAt} />
                    </div>
                    <dl className="grid grid-cols-2 gap-3 tabular-nums">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Fecha de detección
                            </dt>
                            <dd>
                                <time dateTime={incident.detectedAt}>
                                    {syncDate.format(
                                        new Date(incident.detectedAt),
                                    )}
                                </time>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Carga de sincronización
                            </dt>
                            <dd>#{incident.runId}</dd>
                        </div>
                        {incident.resolvedAt && (
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Resuelta
                                </dt>
                                <dd>
                                    <time dateTime={incident.resolvedAt}>
                                        {syncDate.format(
                                            new Date(incident.resolvedAt),
                                        )}
                                    </time>
                                </dd>
                            </div>
                        )}
                    </dl>
                    <Separator />
                    <Alert
                        className={
                            incident.resolvedAt
                                ? 'bg-muted/30'
                                : 'border-amber-300/60 bg-amber-50/60 dark:border-amber-800/60 dark:bg-amber-950/30'
                        }
                    >
                        {incident.resolvedAt ? (
                            <Info aria-hidden="true" />
                        ) : (
                            <TriangleAlert
                                aria-hidden="true"
                                className="text-amber-700 dark:text-amber-300"
                            />
                        )}
                        <AlertTitle>Inconsistencia detectada</AlertTitle>
                        <AlertDescription className="wrap-anywhere">
                            <p className="font-medium text-foreground">
                                {cause}
                            </p>
                            {incident.reason && (
                                <p className="text-muted-foreground">
                                    {reasons[incident.reason] ??
                                        incident.reason}
                                </p>
                            )}
                        </AlertDescription>
                    </Alert>
                    {incident.reference.receipt_source_id && (
                        <ReceiptDiagnosis incident={incident} />
                    )}
                    {incident.code ===
                        'employee_primary_position_ambiguous' && (
                        <PrimaryPositions
                            positions={incident.primaryPositions}
                        />
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
