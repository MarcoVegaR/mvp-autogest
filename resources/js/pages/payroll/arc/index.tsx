import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CalendarDays } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, PayrollEmployee } from '@/types';

const money = (value: string | null) =>
    value === null
        ? 'No disponible'
        : new Intl.NumberFormat('es-VE', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }).format(Number(value));

type ArcCertificate = {
    id: number;
    tax_year: number;
    source_document_key: string;
    source_data: Record<string, unknown>;
    annual_listed_remuneration: string | null;
    annual_income_tax_withheld: string | null;
};

type Props = {
    employee: PayrollEmployee;
    certificates: ArcCertificate[];
    isOwnerView?: boolean;
};

export default function ArcIndex({
    employee,
    certificates,
    isOwnerView = false,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: isOwnerView ? 'Mis recibos' : 'Empleados',
            href: isOwnerView ? '/mis-recibos' : '/rrhh/empleados',
        },
        { title: employee.name ?? 'Ficha laboral', href: '#' },
        { title: 'AR-C anual', href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`AR-C · ${employee.name}`} />
            <main className="mx-auto w-full max-w-5xl space-y-5 px-4 py-6 sm:px-6">
                <section className="flex flex-wrap items-end justify-between gap-4 border-b pb-5">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {isOwnerView
                                ? 'Mis comprobantes AR-C'
                                : `Comprobantes AR-C de ${employee.name}`}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isOwnerView
                                ? 'Consulta los comprobantes anuales disponibles.'
                                : `Consulta de Talento Humano · Cédula ${employee.national_id}`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                        <CalendarDays className="size-4 text-primary" />
                        <span>
                            <strong className="text-foreground">
                                {certificates.length}
                            </strong>{' '}
                            {certificates.length === 1
                                ? 'ejercicio disponible'
                                : 'ejercicios disponibles'}
                        </span>
                    </div>
                </section>
                <Button asChild variant="ghost">
                    <Link
                        href={isOwnerView ? '/mis-recibos' : '/rrhh/empleados'}
                    >
                        <ArrowLeft />{' '}
                        {isOwnerView
                            ? 'Volver a mis recibos'
                            : 'Volver a empleados'}
                    </Link>
                </Button>
                <Card className="gap-0 overflow-hidden py-0">
                    <CardHeader className="border-b py-5">
                        <CardTitle className="text-base">
                            Historial de comprobantes anuales
                        </CardTitle>
                        <p className="text-sm text-muted-foreground">
                            Importes acumulados por ejercicio fiscal.
                        </p>
                    </CardHeader>
                    <CardContent className="divide-y p-0">
                        {certificates.map((certificate) => (
                            <div
                                key={certificate.id}
                                className="flex flex-wrap items-center justify-between gap-4 p-4"
                            >
                                <div className="space-y-1">
                                    <h2 className="font-semibold">
                                        Ejercicio fiscal {certificate.tax_year}{' '}
                                        ·{' '}
                                        {String(
                                            certificate.source_data
                                                .payroll_name ??
                                                certificate.source_document_key,
                                        )}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Remuneración:{' '}
                                        {money(
                                            certificate.annual_listed_remuneration,
                                        )}{' '}
                                        · ISLR retenido:{' '}
                                        {money(
                                            certificate.annual_income_tax_withheld,
                                        )}
                                    </p>
                                </div>
                                <Button asChild>
                                    <Link
                                        href={
                                            isOwnerView
                                                ? `/mis-ar-c/${certificate.id}`
                                                : `/rrhh/empleados/${employee.id}/arc/${certificate.id}`
                                        }
                                    >
                                        Ver comprobante
                                    </Link>
                                </Button>
                            </div>
                        ))}
                        {certificates.length === 0 && (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                No hay comprobantes AR-C disponibles.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </main>
        </AppLayout>
    );
}
