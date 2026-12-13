export const scopeLabels = {
    all: 'Todas las fichas',
    active: 'Personal activo',
    observed: 'Fichas observadas',
    portal: 'Padrón del portal',
};

export type Filters = {
    search?: string;
    unit?: string[];
    location_node?: string;
    location_direction?: string;
    location_direct?: boolean | string;
    location_unconfirmed?: boolean | string;
    type?: string[];
    status?: string[];
    scope?: keyof typeof scopeLabels;
    page?: number | string;
};

export type Choice = { value: string; label: string };

export type Employee = {
    id: number;
    name: string | null;
    national_id: string | null;
    employment_status: string | null;
    hire_date: string | null;
    employee_type: string | null;
    contract_unconfirmed: boolean;
    historical_only: boolean;
    presence:
        | 'observed'
        | 'unconfirmed_absence'
        | 'unconfirmed_identity'
        | 'transferred';
    unit: string | null;
    location: string | null;
    job: string | null;
    ambiguous_position: boolean;
    link: { active_account: boolean | null; access_enabled: boolean } | null;
    actions: { label: string; href: string }[];
};

const calendar = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});
const timestamp = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Caracas',
});

export function calendarDate(value: string | null) {
    return value ? calendar.format(new Date(value)) : 'No informada';
}

export function syncDate(value: string | null) {
    return value
        ? timestamp.format(new Date(value))
        : 'Sin carga válida registrada';
}

export function positionLabel(employee: Employee, field: 'unit' | 'job') {
    return employee.ambiguous_position
        ? 'Puesto principal por confirmar'
        : (employee[field] ?? 'No informado');
}

export function accountLabel(employee: Employee) {
    if (employee.link?.active_account === true) {
        return 'Cuenta activa';
    }

    if (employee.link?.active_account === false) {
        return 'Cuenta inactiva';
    }

    return 'Cuenta no informada';
}

export const presenceLabels = {
    observed: 'Observado en SIGA',
    unconfirmed_absence: 'Pendiente de confirmar',
    unconfirmed_identity: 'Pendiente de confirmar',
    transferred: 'Trasladado',
};
