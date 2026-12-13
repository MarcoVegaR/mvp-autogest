import { Head, Link } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/system/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { index, show } from '@/routes/payroll/employees';
import {
    accountLabel,
    calendarDate,
    positionLabel,
    presenceLabels,
    syncDate,
} from './employee';
import type { Employee, Filters } from './employee';
import { ManageLink } from './manage-link';

type Position = {
    position_source_id?: string;
    position_code?: string | null;
    job_title?: string | null;
    organizational_unit_name?: string | null;
    is_primary?: boolean;
    valid_from?: string | null;
    valid_until?: string | null;
};

type Props = {
    employee: Employee & {
        employee_number: string | null;
        positions: Position[];
        last_seen: string | null;
    };
    filters: Filters;
    lastApplied: string | null;
    canManageLink: boolean;
};

export default function EmployeeDetails({
    employee,
    filters,
    lastApplied,
    canManageLink,
}: Props) {
    const [managingLink, setManagingLink] = useState(false);
    const directory = index.url({ query: filters });
    const records = [
        ['Cédula', employee.national_id ?? 'No informada'],
        ['Expediente', employee.employee_number ?? 'No informado'],
        ['Fecha de ingreso a la Alcaldía', calendarDate(employee.hire_date)],
        ['Unidad de adscripción', positionLabel(employee, 'unit')],
        ['Cargo', positionLabel(employee, 'job')],
        ['Tipo de empleado', employee.employee_type ?? 'Sin homologar'],
        ...(employee.contract_unconfirmed
            ? [['Contrato', 'Vigencia por confirmar']]
            : []),
        ['Estado laboral SIGA', employee.employment_status ?? 'No informado'],
        ['Presencia en el origen', presenceLabels[employee.presence]],
        [
            'Vínculo',
            employee.link
                ? `Vinculado · ${accountLabel(employee)}`
                : 'Sin vínculo',
        ],
        ...(employee.link
            ? [
                  [
                      'Consulta propia en el vínculo',
                      employee.link.access_enabled
                          ? 'Habilitada'
                          : 'Deshabilitada',
                  ],
              ]
            : []),
        ['Última carga válida de Empleados', syncDate(lastApplied)],
        ['Última observación de la ficha', syncDate(employee.last_seen)],
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Empleados', href: directory },
                {
                    title: 'Ficha laboral',
                    href: show.url(employee.id, { query: filters }),
                },
            ]}
        >
            <Head title="Ficha laboral" />
            <div className="space-y-5 p-4 sm:p-6">
                <PageHeader
                    title={employee.name ?? 'Ficha laboral'}
                    description={
                        employee.historical_only
                            ? 'Ficha incorporada solo para consulta histórica.'
                            : 'Ficha laboral de Chacao.'
                    }
                    icon={UserRound}
                    actions={
                        <Button asChild variant="outline">
                            <Link href={directory}>Volver a Empleados</Link>
                        </Button>
                    }
                />
                <Card className="p-5">
                    <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                        {records.map(([label, value]) => (
                            <div key={label} className="grid gap-1">
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="text-sm font-medium">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </Card>
                <Card className="gap-3 p-5">
                    <h2 className="font-semibold">
                        Puestos de la última observación SIGA
                    </h2>
                    {employee.ambiguous_position && (
                        <p className="text-sm font-medium">
                            Puesto principal por confirmar
                        </p>
                    )}
                    {employee.positions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            SIGA no informó puestos vigentes.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {employee.positions.map((position) => (
                                <li
                                    key={
                                        position.position_source_id ??
                                        position.position_code
                                    }
                                    className="flex flex-wrap items-start justify-between gap-3 py-3 text-sm"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {position.job_title ??
                                                'Cargo no informado'}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {position.organizational_unit_name ??
                                                'Unidad no informada'}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {position.position_code && (
                                            <Badge variant="outline">
                                                Puesto {position.position_code}
                                            </Badge>
                                        )}
                                        {position.is_primary && (
                                            <Badge variant="secondary">
                                                Principal según SIGA
                                            </Badge>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                {(employee.actions.length > 0 || canManageLink) && (
                    <div className="flex flex-wrap gap-2">
                        {canManageLink && (
                            <Button
                                variant="outline"
                                onClick={() => setManagingLink(true)}
                            >
                                Gestionar vínculo
                            </Button>
                        )}
                        {employee.actions.map(({ href, label }) => (
                            <Button asChild key={href} variant="outline">
                                <Link href={href}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                )}
                {managingLink && (
                    <ManageLink
                        employee={employee}
                        onClose={() => setManagingLink(false)}
                    />
                )}
            </div>
        </AppLayout>
    );
}
