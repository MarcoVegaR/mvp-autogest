import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileBadge, Printer } from 'lucide-react';

import { index as employeesIndex } from '@/actions/App/Http/Controllers/Payroll/EmployeeDirectoryController';
import {
    employeeCertificate,
    employmentCertificate,
    issueEmployeeCertificate,
    issueEmploymentCertificate,
} from '@/actions/App/Http/Controllers/Payroll/ReceiptController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatSigaText } from '@/lib/siga-display';
import { dashboard } from '@/routes';
import type { BreadcrumbItem, PayrollEmployee } from '@/types';
import DocumentVerification from './documents/document-verification';

type Props = {
    employee: PayrollEmployee;
    issuedOn: string;
    employmentType: string;
    verificationQrUrl: string | null;
    issuerName: string | null;
    isHrView?: boolean;
    isIssued: boolean;
    canIssue: boolean;
    eligibilityIssue: string | null;
};

const dateFormat = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeZone: 'UTC',
});

function formatDate(value: string | null): string {
    return value ? dateFormat.format(new Date(value)) : 'No disponible';
}

export default function Certificate({
    employee,
    issuedOn,
    employmentType,
    verificationQrUrl,
    issuerName,
    isHrView = false,
    isIssued,
    canIssue,
    eligibilityIssue,
}: Props) {
    const issueForm = useForm({ certificate: '' });
    const position = employee.positions?.[0];
    const back = isHrView ? employeesIndex() : dashboard();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: isHrView ? 'Empleados' : 'Panel', href: back },
        {
            title: 'Constancia de trabajo',
            href: isHrView
                ? employeeCertificate(employee.id)
                : employmentCertificate(),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Constancia de trabajo" />

            <main className="mx-auto w-full max-w-4xl space-y-4 px-4 py-5 sm:px-6">
                <nav
                    aria-label="Acciones de la constancia"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-3 py-2 print:hidden"
                >
                    <Button variant="outline" asChild>
                        <Link href={back}>
                            <ArrowLeft />
                            {isHrView
                                ? 'Volver a empleados'
                                : 'Volver al portal'}
                        </Link>
                    </Button>
                    <div className="flex flex-wrap gap-2">
                        {canIssue && !eligibilityIssue && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    issueForm.submit(
                                        isHrView
                                            ? issueEmployeeCertificate(
                                                  employee.id,
                                              )
                                            : issueEmploymentCertificate(),
                                    );
                                }}
                            >
                                <Button
                                    type="submit"
                                    variant={isIssued ? 'outline' : 'default'}
                                    disabled={issueForm.processing}
                                >
                                    <FileBadge />
                                    {issueForm.processing
                                        ? 'Emitiendo…'
                                        : isIssued
                                          ? 'Emitir nueva constancia'
                                          : 'Obtener constancia'}
                                </Button>
                            </form>
                        )}
                        {isIssued && (
                            <Button onClick={() => window.print()}>
                                <Printer />
                                Imprimir o guardar en PDF
                            </Button>
                        )}
                    </div>
                </nav>

                {(issueForm.errors.certificate || eligibilityIssue) && (
                    <p
                        role="alert"
                        className="rounded-lg border border-destructive/40 p-4 text-sm text-destructive print:hidden"
                    >
                        {issueForm.errors.certificate ?? eligibilityIssue}
                    </p>
                )}

                {!isIssued && (
                    <section className="rounded-xl border bg-card p-6">
                        <h1 className="text-xl font-semibold">
                            Constancia de trabajo
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {canIssue
                                ? 'Una vez emitida, podrás imprimirla o guardarla en PDF.'
                                : 'No hay una constancia emitida disponible para consultar.'}
                        </p>
                    </section>
                )}

                {isIssued && (
                    <article className="payroll-print-paper certificate-paper relative isolate mx-auto flex min-h-[1056px] w-full max-w-[816px] flex-col overflow-hidden bg-white px-[9%] pt-16 pb-28 text-black shadow-lg">
                        <img
                            src="/images/payroll/chacao-letterhead.png"
                            alt=""
                            className="payroll-letterhead pointer-events-none absolute inset-0 -z-10 h-[1056px] w-full object-fill"
                        />
                        <header className="mx-auto w-fit text-center text-[10px] leading-snug sm:text-[11px]">
                            <p>REPÚBLICA BOLIVARIANA DE VENEZUELA</p>
                            <p>ESTADO BOLIVARIANO DE MIRANDA</p>
                            <p>MUNICIPIO CHACAO</p>
                            <p>ALCALDÍA DEL MUNICIPIO CHACAO</p>
                            <p>G200001941</p>
                        </header>

                        <h1 className="mt-20 text-center text-xl font-bold uppercase">
                            Constancia de trabajo
                        </h1>
                        <section className="mt-8 space-y-5 text-[13px] leading-7">
                            <p>
                                Se hace constar que{' '}
                                <strong>{employee.name}</strong>, titular de la
                                cédula de identidad N.º{' '}
                                <strong>{employee.national_id}</strong>, presta
                                servicios en la Alcaldía del Municipio Chacao
                                desde el{' '}
                                <strong>
                                    {formatDate(employee.hire_date)}
                                </strong>{' '}
                                y se desempeña en el cargo de{' '}
                                <strong>
                                    {formatSigaText(position?.title ?? '')}
                                </strong>
                                {position?.unit && (
                                    <>
                                        {' '}
                                        en{' '}
                                        <strong>
                                            {formatSigaText(position.unit)}
                                        </strong>
                                    </>
                                )}
                                . Su condición laboral es{' '}
                                <strong>
                                    {employmentType.toLocaleLowerCase('es-VE')}
                                </strong>
                                .
                            </p>
                            <p>
                                Emitida en Chacao el{' '}
                                <strong>{formatDate(issuedOn)}</strong>.
                            </p>
                        </section>

                        <div className="mt-14 text-center text-[13px]">
                            <p className="font-bold">{issuerName}</p>
                            <p>Dirección de Talento Humano</p>
                        </div>

                        {verificationQrUrl && (
                            <div className="mt-8 flex justify-center">
                                <DocumentVerification
                                    qrUrl={verificationQrUrl}
                                />
                            </div>
                        )}
                    </article>
                )}
            </main>
        </AppLayout>
    );
}
