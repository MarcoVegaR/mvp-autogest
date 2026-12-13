import { Head, router } from '@inertiajs/react';
import { Search, Users } from 'lucide-react';
import { useState } from 'react';

import {
    arcCertificates,
    employeeReceipts,
} from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import { employeeCertificate } from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import { PageHeader } from '@/components/system/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { index as employeesIndex } from '@/routes/payroll/employees';
import type { BreadcrumbItem } from '@/types';

type Employee = {
    id: number;
    name: string;
    national_id: string;
    employee_number: string | null;
    employment_status: string | null;
    access_enabled: boolean;
    user: { id: number; name: string; email: string } | null;
};

type Props = {
    employees: {
        data: Employee[];
        links: { url: string | null; label: string; active: boolean }[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: { search?: string; receipt_search?: string };
    receiptEmployees: (Employee & { published_receipts_count: number })[];
    canViewAnyReceipts: boolean;
    canViewAnyCertificates: boolean;
};

export default function EmployeeDirectory({
    employees,
    filters,
    receiptEmployees,
    canViewAnyReceipts,
    canViewAnyCertificates,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [receiptSearch, setReceiptSearch] = useState(
        filters.receipt_search ?? '',
    );
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Empleados', href: employeesIndex.url() },
    ];

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            employeesIndex.url(),
            { ...filters, search: search || undefined },
            { preserveState: true, replace: true },
        );
    }

    function searchReceipts(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            employeesIndex.url(),
            { ...filters, receipt_search: receiptSearch || undefined },
            { preserveState: true, replace: true },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Directorio de empleados" />
            <main className="space-y-6 px-4 py-6 sm:px-6">
                <PageHeader
                    icon={Users}
                    title="Directorio de empleados"
                    description="Padrón importado desde SIGA. Los datos laborales son de solo lectura."
                />
                <Card>
                    <CardContent className="space-y-4 p-5">
                        <div>
                            <h2 className="font-semibold">
                                Buscar recibos de cualquier trabajador
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Busca por nombre, cédula o número de empleado.
                                Solo aparecen recibos publicables.
                            </p>
                        </div>
                        <form
                            onSubmit={searchReceipts}
                            className="flex max-w-xl gap-2"
                        >
                            <Input
                                value={receiptSearch}
                                onChange={(event) =>
                                    setReceiptSearch(event.target.value)
                                }
                                placeholder="Buscar trabajador para consultar sus recibos"
                            />
                            <Button type="submit" variant="secondary">
                                <Search /> Buscar recibos
                            </Button>
                        </form>
                        {receiptEmployees.length > 0 && (
                            <div className="divide-y rounded-lg border">
                                {receiptEmployees.map((employee) => (
                                    <div
                                        key={employee.id}
                                        className="flex flex-wrap items-center justify-between gap-3 p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {employee.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                C.I. {employee.national_id} ·{' '}
                                                {
                                                    employee.published_receipts_count
                                                }{' '}
                                                recibos disponibles
                                            </p>
                                        </div>
                                        {canViewAnyReceipts && (
                                            <Button asChild variant="outline">
                                                <a
                                                    href={
                                                        employeeReceipts(
                                                            employee.id,
                                                        ).url
                                                    }
                                                >
                                                    Consultar recibos
                                                </a>
                                            </Button>
                                        )}
                                        {canViewAnyCertificates && (
                                            <Button asChild variant="outline">
                                                <a
                                                    href={
                                                        employeeCertificate(
                                                            employee.id,
                                                        ).url
                                                    }
                                                >
                                                    Ver constancia
                                                </a>
                                            </Button>
                                        )}
                                        {canViewAnyCertificates && (
                                            <Button asChild variant="outline">
                                                <a
                                                    href={
                                                        arcCertificates(
                                                            employee.id,
                                                        ).url
                                                    }
                                                >
                                                    AR-C anual
                                                </a>
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                        {filters.receipt_search &&
                            receiptEmployees.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    No hay empleados con recibos disponibles
                                    para esa búsqueda.
                                </p>
                            )}
                    </CardContent>
                </Card>
                <form onSubmit={submit} className="flex max-w-xl gap-2">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Nombre, cédula o número de empleado"
                    />
                    <Button type="submit" variant="secondary">
                        <Search /> Buscar
                    </Button>
                </form>
                <Card>
                    <CardContent className="divide-y p-0">
                        {employees.data.map((employee) => (
                            <div
                                key={employee.id}
                                className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between"
                            >
                                <div>
                                    <p className="font-medium">
                                        {employee.name}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        C.I. {employee.national_id} · Empleado{' '}
                                        {employee.employee_number ??
                                            'sin número'}{' '}
                                        · Estatus SIGA{' '}
                                        {employee.employment_status ??
                                            'no disponible'}
                                    </p>
                                    <p className="text-sm">
                                        {employee.user
                                            ? `Cuenta: ${employee.user.name} (${employee.user.email})`
                                            : 'Sin cuenta vinculada'}{' '}
                                        · Acceso{' '}
                                        {employee.access_enabled
                                            ? 'habilitado'
                                            : 'no habilitado'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {canViewAnyReceipts && (
                                        <Button asChild variant="secondary">
                                            <a
                                                href={
                                                    employeeReceipts(
                                                        employee.id,
                                                    ).url
                                                }
                                            >
                                                Ver recibos
                                            </a>
                                        </Button>
                                    )}
                                    {canViewAnyCertificates && (
                                        <Button asChild variant="outline">
                                            <a
                                                href={
                                                    employeeCertificate(
                                                        employee.id,
                                                    ).url
                                                }
                                            >
                                                Constancia
                                            </a>
                                        </Button>
                                    )}
                                    {canViewAnyCertificates && (
                                        <Button asChild variant="outline">
                                            <a
                                                href={
                                                    arcCertificates(employee.id)
                                                        .url
                                                }
                                            >
                                                AR-C
                                            </a>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                        {employees.data.length === 0 && (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                No se encontraron empleados.
                            </p>
                        )}
                    </CardContent>
                </Card>
                <nav className="flex flex-wrap gap-2" aria-label="Paginación">
                    {employees.prev_page_url && (
                        <Button asChild size="sm" variant="outline">
                            <a href={employees.prev_page_url}>Anterior</a>
                        </Button>
                    )}
                    {employees.next_page_url && (
                        <Button asChild size="sm" variant="outline">
                            <a href={employees.next_page_url}>Siguiente</a>
                        </Button>
                    )}
                </nav>
            </main>
        </AppLayout>
    );
}
