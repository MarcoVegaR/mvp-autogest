import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, PayrollEmployee } from '@/types';

type Month = {
    source_order: number;
    payment_month: number;
    first_payment_date: string | null;
    last_payment_date: string | null;
    listed_remuneration: string | null;
    income_tax_withheld: string | null;
    source_data: Record<string, unknown>;
};

type Certificate = {
    tax_year: number;
    data_status: string | null;
    annual_listed_remuneration: string | null;
    annual_income_tax_withheld: string | null;
    source_data: Record<string, unknown>;
};

type Props = {
    employee: PayrollEmployee;
    certificate: Certificate;
    monthlies: Month[];
    isHrView?: boolean;
};

const monthNames = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic',
];
const money = (value: string | null) =>
    value === null
        ? '—'
        : new Intl.NumberFormat('es-VE', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }).format(Number(value));
const sourceString = (source: Record<string, unknown>, key: string) => {
    const value = source[key];

    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : null;
};

export default function ArcShow({
    employee,
    certificate,
    monthlies,
    isHrView = false,
}: Props) {
    const source = certificate.source_data;
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: isHrView ? 'Empleados' : 'Mis recibos',
            href: isHrView ? '/rrhh/empleados' : '/mis-recibos',
        },
        {
            title: employee.name ?? 'Ficha laboral',
            href: isHrView ? `/rrhh/empleados/${employee.id}/arc` : '/mis-ar-c',
        },
        { title: `AR-C ${certificate.tax_year}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`AR-C ${certificate.tax_year} · ${employee.name}`} />
            <main className="mx-auto w-full max-w-5xl space-y-5 px-4 py-6 print:max-w-none print:p-0">
                <div className="flex justify-between print:hidden">
                    <Button asChild variant="ghost">
                        <Link
                            href={
                                isHrView
                                    ? `/rrhh/empleados/${employee.id}/arc`
                                    : '/mis-ar-c'
                            }
                        >
                            <ArrowLeft /> Volver a ejercicios
                        </Link>
                    </Button>
                    <Button onClick={() => window.print()}>
                        <Printer /> Imprimir AR-C
                    </Button>
                </div>
                <article className="payroll-print-paper arc-paper relative mx-auto w-full max-w-[816px] overflow-hidden bg-white text-[11px] leading-tight text-black shadow-lg">
                    <img
                        src="/images/payroll/chacao-letterhead.png"
                        alt=""
                        aria-hidden="true"
                        className="payroll-letterhead pointer-events-none absolute inset-0 hidden object-fill print:block"
                    />
                    <div className="arc-content relative z-10">
                        <header className="mx-auto w-fit text-center text-[10px] leading-snug sm:text-[11px]">
                            <p>REPÚBLICA BOLIVARIANA DE VENEZUELA</p>
                            <p>ESTADO BOLIVARIANO DE MIRANDA</p>
                            <p>MUNICIPIO CHACAO</p>
                            <p>ALCALDÍA DEL MUNICIPIO CHACAO</p>
                            <p>G200001941</p>
                        </header>
                        <div className="mt-20 text-center print:mt-3">
                            <h1 className="text-2xl font-black">AR-C</h1>
                            <p className="font-semibold">
                                IMPUESTO SOBRE LA RENTA
                            </p>
                            <p>
                                COMPROBANTE ANUAL · EJERCICIO{' '}
                                {certificate.tax_year}
                            </p>
                        </div>

                        <section className="mt-6 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-4">
                            <Field
                                label="Beneficiario de las remuneraciones"
                                value={
                                    employee.name ?? 'No informado en fuente'
                                }
                            />
                            <Field
                                label="Cédula de identidad"
                                value={
                                    employee.national_id ??
                                    'No informada en fuente'
                                }
                            />
                            <Field
                                label="RIF contribuyente"
                                value={
                                    sourceString(source, 'beneficiary_rif') ??
                                    sourceString(source, 'rif_beneficiary') ??
                                    'No disponible en fuente'
                                }
                            />
                            <Field
                                label="Ejercicio fiscal"
                                value={String(certificate.tax_year)}
                            />
                        </section>

                        <section className="mt-4">
                            <h2 className="font-bold uppercase">
                                Datos del agente de retención
                            </h2>
                            <div className="mt-2 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-4">
                                <Field
                                    label="Razón social"
                                    value={
                                        sourceString(
                                            source,
                                            'withholding_agent_name',
                                        ) ?? 'No informada en fuente'
                                    }
                                />
                                <Field
                                    label="RIF agente de retención"
                                    value={
                                        sourceString(
                                            source,
                                            'withholding_agent_rif',
                                        ) ?? 'No disponible en fuente'
                                    }
                                />
                                <Field
                                    label="Funcionario autorizado"
                                    value={
                                        sourceString(
                                            source,
                                            'authorized_official_name',
                                        ) ?? 'No informado en fuente'
                                    }
                                />
                                <Field
                                    label="Cédula del funcionario"
                                    value={
                                        sourceString(
                                            source,
                                            'authorized_official_national_id',
                                        ) ?? 'No informada en fuente'
                                    }
                                />
                                <Field
                                    label="Dirección fiscal"
                                    value={
                                        sourceString(
                                            source,
                                            'withholding_agent_address',
                                        ) ?? 'No informada en fuente'
                                    }
                                />
                                <Field
                                    label="Cargo del funcionario"
                                    value={
                                        sourceString(
                                            source,
                                            'signatory_title',
                                        ) ?? 'No informado en fuente'
                                    }
                                />
                                <Field
                                    label="Autoridad de firma"
                                    value={
                                        sourceString(
                                            source,
                                            'signatory_authority',
                                        ) ?? 'No informada en fuente'
                                    }
                                />
                                <Field
                                    label="Ciudad y teléfono"
                                    value={
                                        [
                                            sourceString(
                                                source,
                                                'withholding_agent_city',
                                            ),
                                            sourceString(
                                                source,
                                                'withholding_agent_phone',
                                            ),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                        'No informados en fuente'
                                    }
                                />
                            </div>
                        </section>

                        <section className="mt-5">
                            <h2 className="text-center font-bold uppercase">
                                Información del impuesto retenido y enterado
                            </h2>
                            <table className="mt-2 w-full text-right">
                                <thead>
                                    <tr className="border-b border-slate-400 text-left">
                                        <th className="py-2">Mes</th>
                                        <th className="py-2 text-right">
                                            Tasa o cantidad
                                        </th>
                                        <th className="py-2 text-right">
                                            Remuneraciones pagadas o abonadas
                                        </th>
                                        <th className="py-2 text-right">
                                            Impuesto retenido
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {monthlies.map((month) => (
                                        <tr
                                            key={month.source_order}
                                            className="border-b border-slate-100"
                                        >
                                            <td className="py-1 text-left">
                                                {monthNames[
                                                    month.payment_month - 1
                                                ] ?? month.payment_month}
                                            </td>
                                            <td>
                                                {sourceString(
                                                    month.source_data,
                                                    'withholding_rate_or_quantity',
                                                ) ?? 'No informada'}
                                            </td>
                                            <td>
                                                {money(
                                                    month.listed_remuneration,
                                                )}
                                            </td>
                                            <td>
                                                {money(
                                                    month.income_tax_withheld,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="font-bold">
                                        <th
                                            colSpan={2}
                                            className="py-2 text-left"
                                        >
                                            Totales anuales
                                        </th>
                                        <td>
                                            {money(
                                                certificate.annual_listed_remuneration,
                                            )}
                                        </td>
                                        <td>
                                            {money(
                                                certificate.annual_income_tax_withheld,
                                            )}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </section>
                    </div>
                </article>
            </main>
            <style>{`@media print { body * { visibility: hidden !important; } .arc-paper, .arc-paper * { visibility: visible !important; } .arc-paper { position: absolute !important; left: 0; top: 0; } }`}</style>
        </AppLayout>
    );
}

function Field({ label, value }: { label: string; value: string }) {
    return (
        <p>
            <strong>{label}:</strong>
            <br />
            {value}
        </p>
    );
}
