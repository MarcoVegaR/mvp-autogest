import { Head } from '@inertiajs/react';

type Props = {
    valid: boolean;
    documentType: string;
    reference: string;
    issuedAt: string;
    status: 'issued' | 'superseded' | 'annulled';
    experimental: boolean;
    period: string | null;
};

const documentLabels: Record<string, string> = {
    receipt: 'Recibo de nómina',
    certificate: 'Constancia de trabajo',
    arc: 'AR-C',
};

const statusLabels: Record<Props['status'], string> = {
    issued: 'Emitida',
    superseded: 'Sustituida',
    annulled: 'Anulada',
};

const issuedAtFormat = new Intl.DateTimeFormat('es-VE', {
    dateStyle: 'long',
    timeStyle: 'short',
    timeZone: 'America/Caracas',
});

export default function VerifyDocument({
    valid,
    documentType,
    reference,
    issuedAt,
    status,
    experimental,
    period,
}: Props) {
    return (
        <>
            <Head title="Verificación de documento" />
            <main className="mx-auto max-w-2xl px-4 py-12">
                <section className="space-y-6 rounded-2xl border bg-card p-6 shadow-sm sm:p-8">
                    <div>
                        <p className="text-sm font-medium text-muted-foreground">
                            Alcaldía del Municipio Chacao
                        </p>
                        <h1 className="mt-2 text-2xl font-semibold">
                            Verificación de documento
                        </h1>
                    </div>

                    <div
                        role={valid ? 'status' : 'alert'}
                        className={`rounded-lg border p-4 ${valid ? 'border-border' : 'border-destructive/50 text-destructive'}`}
                    >
                        <p className="font-semibold">
                            {valid
                                ? 'Integridad del registro confirmada'
                                : 'No se pudo confirmar la integridad'}
                        </p>
                        <p className="mt-1 text-sm">
                            Estado de la emisión: {statusLabels[status]}
                        </p>
                    </div>

                    {experimental && (
                        <p className="rounded-lg bg-muted p-4 text-sm">
                            Documento experimental. Esta consulta verifica el
                            registro de Autogestión; no constituye firma
                            electrónica ni otorga validez oficial.
                        </p>
                    )}

                    <dl className="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Tipo</dt>
                            <dd className="font-medium">
                                {documentLabels[documentType] ??
                                    'Documento experimental'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Referencia
                            </dt>
                            <dd className="font-medium">{reference}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Fecha de emisión
                            </dt>
                            <dd className="font-medium">
                                {issuedAtFormat.format(new Date(issuedAt))}
                            </dd>
                        </div>
                        {period && (
                            <div>
                                <dt className="text-muted-foreground">
                                    Período
                                </dt>
                                <dd className="font-medium">{period}</dd>
                            </div>
                        )}
                    </dl>

                    <p className="border-t pt-4 text-xs text-muted-foreground">
                        La comprobación confirma únicamente que el registro
                        existe y que su instantánea no ha cambiado. No demuestra
                        que una copia impresa coincida íntegramente con el
                        original ni sustituye la validación institucional.
                    </p>
                </section>
            </main>
        </>
    );
}
