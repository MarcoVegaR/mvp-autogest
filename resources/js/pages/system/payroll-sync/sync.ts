import { Files, Layers3, UsersRound } from 'lucide-react';

export const names = {
    employees: 'Empleados',
    receipts: 'Recibos',
    arc: 'AR-C',
};
export type Dataset = keyof typeof names;

export const datasetIcons = {
    employees: UsersRound,
    receipts: Files,
    arc: Layers3,
};

export type SyncRun = {
    dataset: Dataset;
    status: 'pending' | 'running' | 'applied' | 'failed' | 'skipped';
    startedAt: string | null;
    finishedAt: string | null;
    failureCode: string | null;
    counts: Record<string, number> | null;
    notVisibleToWorkers: Array<{
        payroll_code: string | null;
        period: string | null;
        exercise: string;
        payroll_status: number;
        receipt_count: number;
    }>;
    backup: {
        reference: string;
        cutoffAt: string;
        validatedAt: string;
        sizeBytes: number;
    } | null;
};

export type SyncOperation = {
    id: string;
    trigger: 'manual' | 'scheduled';
    requestedBy: number | null;
    requestedAt: string;
    runs: SyncRun[];
};

export const metrics = [
    ['read', 'leídos'],
    ['accepted', 'aceptados'],
    ['excluded', 'excluidos'],
    ['pending', 'pendientes'],
    ['held', 'retenidos'],
    ['not_visible_to_workers', 'no visibles para trabajadores'],
    ['incidents', 'incidencias'],
] as const;

export const syncNumber = new Intl.NumberFormat('es-VE');

export const reasons: Record<string, string> = {
    disabled: 'Deshabilitado en este ambiente',
    overlap: 'Ya había una sincronización en curso',
    employees_required: 'Requiere una carga válida de Empleados',
    empty_employee_roster: 'SIGA devolvió un padrón vacío',
    siga_query_timeout: 'SIGA excedió el tiempo de consulta',
    siga_permissions: 'El lector no tiene los permisos requeridos',
    siga_contract: 'Las vistas no coinciden con el contrato SIGA v1',
    siga_configuration: 'Falta configurar el origen SIGA',
    siga_unavailable: 'SIGA no está disponible',
    siga_authentication: 'SIGA rechazó la cuenta técnica',
    siga_destination: 'El destino SIGA no se pudo comprobar',
    local_application_failed: 'No se pudo aplicar la carga local',
    backup_configuration: 'Falta configurar el respaldo previo',
    backup_dump_failed: 'Falló la creación del respaldo previo',
    backup_permissions_failed:
        'No se pudo asegurar el acceso privado al respaldo',
    backup_validation_failed: 'No se pudo validar el respaldo previo',
    backup_failed: 'Falló el respaldo previo',
    worker_interrupted: 'El proceso se interrumpió',
    operation_interrupted: 'La operación anterior se interrumpió',
};

export const syncDate = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Caracas',
});
