import {
    Ban,
    CircleCheck,
    CircleMinus,
    CircleX,
    Clock3,
    RefreshCw,
    TriangleAlert,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import type { SyncRun } from './sync';

const neutral = 'border-border bg-muted text-muted-foreground';
const warning =
    'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/50 dark:text-amber-200';

const results = {
    pending: { label: 'Pendiente', icon: Clock3, style: warning },
    queued: { label: 'En cola', icon: Clock3, style: neutral },
    running: {
        label: 'En curso',
        icon: RefreshCw,
        style: 'border-primary/20 bg-primary/10 text-primary',
    },
    applied: {
        label: 'Aplicado',
        icon: CircleCheck,
        style: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800/60 dark:bg-emerald-950/50 dark:text-emerald-200',
    },
    appliedPending: {
        label: 'Aplicado con pendientes',
        icon: TriangleAlert,
        style: warning,
    },
    appliedIncidents: {
        label: 'Aplicado con incidencias',
        icon: TriangleAlert,
        style: warning,
    },
    failed: {
        label: 'Fallido',
        icon: CircleX,
        style: 'border-destructive/20 bg-destructive/10 text-red-900 dark:text-red-200',
    },
    skipped: { label: 'Omitido', icon: CircleMinus, style: neutral },
    disabled: { label: 'Deshabilitado', icon: Ban, style: neutral },
    noValidLoad: { label: 'Sin cargas válidas', icon: Ban, style: neutral },
    noRecentRuns: {
        label: 'Sin intentos recientes',
        icon: Clock3,
        style: neutral,
    },
};

function displayResult(run: SyncRun): keyof typeof results {
    if (run.status === 'pending' && !run.failureCode) {
        return 'queued';
    }

    if (run.status === 'applied' && run.counts?.pending) {
        return 'appliedPending';
    }

    if (run.status === 'applied' && run.counts?.incidents) {
        return 'appliedIncidents';
    }

    return run.status;
}

export function SyncResultBadge({
    run,
    enabled = true,
    hasValidLoad = false,
    waitingForTurn = false,
}: {
    run?: SyncRun;
    enabled?: boolean;
    hasValidLoad?: boolean;
    waitingForTurn?: boolean;
}) {
    let result: keyof typeof results = hasValidLoad
        ? 'noRecentRuns'
        : 'noValidLoad';

    if (!enabled) {
        result = 'disabled';
    } else if (run) {
        result =
            waitingForTurn && run.status === 'pending'
                ? 'pending'
                : displayResult(run);
    }

    const { icon: Icon, label, style } = results[result];

    return (
        <Badge variant="outline" className={`rounded-full ${style}`}>
            <Icon aria-hidden="true" />
            {label}
        </Badge>
    );
}
