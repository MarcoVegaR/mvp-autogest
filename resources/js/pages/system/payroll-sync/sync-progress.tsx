import { RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { names } from './sync';
import type { SyncRun } from './sync';
import { SyncResultBadge } from './sync-result-badge';

function ElapsedTime({ startedAt }: { startedAt: number }) {
    const [now, setNow] = useState(Date.now);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    const seconds = Math.max(0, Math.floor((now - startedAt) / 1000));

    return (
        <p className="text-xs text-muted-foreground tabular-nums">
            Tiempo transcurrido: {Math.floor(seconds / 60)} min {seconds % 60} s
        </p>
    );
}

export function SyncProgress({
    runs,
    active,
}: {
    runs: SyncRun[];
    active: SyncRun;
}) {
    const general = runs.length > 1;
    const finished = runs.filter(
        ({ finishedAt }) => finishedAt !== null,
    ).length;
    const startedAt = Math.min(
        ...runs.flatMap(({ startedAt }) => {
            const value = startedAt ? Date.parse(startedAt) : NaN;

            return Number.isFinite(value) ? [value] : [];
        }),
    );
    const title = general
        ? 'Sincronización general en curso'
        : `Sincronizando ${active.dataset === 'arc' ? names.arc : names[active.dataset].toLowerCase()}`;

    return (
        <Card className="gap-3 border-primary/15 bg-primary/5 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="flex items-start gap-3">
                    <RefreshCw
                        aria-hidden="true"
                        className="mt-0.5 size-5 shrink-0 text-primary motion-safe:animate-spin"
                    />
                    <div aria-live="polite">
                        <h2 className="text-sm font-semibold">{title}</h2>
                        <p className="text-sm text-muted-foreground">
                            {general
                                ? `${finished} de ${runs.length} conjuntos finalizados`
                                : 'La operación está en ejecución.'}
                        </p>
                    </div>
                </div>
                <Badge
                    variant="outline"
                    className="border-primary/20 bg-primary/10 text-primary"
                >
                    En curso
                </Badge>
            </div>
            {general ? (
                <>
                    <div
                        role="progressbar"
                        aria-label="Avance por conjuntos"
                        aria-valuemin={0}
                        aria-valuemax={runs.length}
                        aria-valuenow={finished}
                        className="flex gap-1"
                    >
                        {runs.map((run) => (
                            <span
                                key={run.dataset}
                                aria-hidden="true"
                                className={`h-2 flex-1 rounded-full ${run.finishedAt ? 'bg-primary' : 'bg-primary/15'}`}
                            />
                        ))}
                    </div>
                    <ul className="grid gap-2 sm:grid-cols-3">
                        {runs.map((run) => (
                            <li
                                key={run.dataset}
                                className="flex flex-wrap items-center gap-2 rounded-lg border bg-background/70 px-3 py-2 text-sm"
                            >
                                <span className="font-medium">
                                    {names[run.dataset]}
                                </span>
                                <SyncResultBadge run={run} waitingForTurn />
                            </li>
                        ))}
                    </ul>
                </>
            ) : (
                <div
                    role="progressbar"
                    aria-label={title}
                    className="relative h-2 overflow-hidden rounded-full bg-primary/15"
                >
                    <span
                        aria-hidden="true"
                        className="absolute inset-y-0 left-1/3 w-1/3 rounded-full bg-primary motion-safe:animate-pulse"
                    />
                </div>
            )}
            {Number.isFinite(startedAt) && (
                <ElapsedTime startedAt={startedAt} />
            )}
        </Card>
    );
}
