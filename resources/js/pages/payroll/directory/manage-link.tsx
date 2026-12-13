import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { link, linkDetails } from '@/routes/payroll/employees';
import type { Employee } from './employee';

const labels = {
    link: 'Vincular cuenta',
    correct: 'Corregir vínculo',
    suspend: 'Suspender consulta propia',
    restore: 'Restituir consulta propia',
    category: 'Aplicar categoría laboral',
};

type Action = keyof typeof labels;
type Details = {
    actions: Action[];
    link: {
        id: number;
        decision_event_id: number | null;
        access_enabled: boolean;
        account: Account;
    } | null;
    candidate: Account | null;
};
type Account = { id: number; name: string; email: string };

async function loadDetails(
    id: number,
    email?: string,
    signal?: AbortSignal,
): Promise<Details> {
    const response = await fetch(linkDetails.url(id, { query: { email } }), {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error('No se pudo consultar el vínculo.');
    }

    return response.json();
}

export function ManageLink({
    employee,
    onClose,
}: {
    employee: Employee;
    onClose: () => void;
}) {
    const [details, setDetails] = useState<Details | null>(null);
    const [action, setAction] = useState<Action>();
    const [email, setEmail] = useState('');
    const [candidate, setCandidate] = useState<Account | null>(null);
    const [notice, setNotice] = useState('');
    const [searching, setSearching] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const form = useForm({ reason: '', evidence: '', decided_by: '' });

    useEffect(() => {
        const controller = new AbortController();
        loadDetails(employee.id, undefined, controller.signal)
            .then(setDetails)
            .catch(() => {
                if (!controller.signal.aborted) {
                    setNotice('No se pudo consultar el vínculo.');
                }
            });

        return () => controller.abort();
    }, [employee.id]);

    const current = details?.link;
    const selecting = action === 'link' || action === 'correct';
    const actions =
        details?.actions.filter((item) => {
            if (!current) {
                return item === 'link';
            }

            if (item === 'suspend') {
                return current.access_enabled;
            }

            if (item === 'restore') {
                return !current.access_enabled;
            }

            return item === 'correct' || item === 'category';
        }) ?? [];

    async function search() {
        setSearching(true);
        setCandidate(null);
        setNotice('');

        try {
            const result = await loadDetails(employee.id, email.trim());

            if (
                result.link?.id !== current?.id ||
                result.link?.decision_event_id !== current?.decision_event_id
            ) {
                setNotice(
                    'El vínculo cambió. Cierra y vuelve a abrir la ficha.',
                );
            } else {
                setCandidate(result.candidate);

                if (!result.candidate) {
                    setNotice(
                        'No se encontró una cuenta disponible con ese correo exacto.',
                    );
                }
            }
        } catch {
            setNotice('No se pudo consultar la cuenta.');
        } finally {
            setSearching(false);
        }
    }

    function apply() {
        form.transform((values) => ({
            ...values,
            action,
            user_id: candidate?.id,
            verified_email: candidate?.email,
            link_id: current?.id,
            decision_event_id: current?.decision_event_id,
        }));
        form.patch(link.url(employee.id), {
            preserveScroll: true,
            onError: () => setConfirm(false),
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Gestionar vínculo</DialogTitle>
                    <DialogDescription>
                        {employee.name ?? 'Ficha SIGA'} · Cédula{' '}
                        {employee.national_id ?? 'no informada'}
                    </DialogDescription>
                </DialogHeader>
                {notice && (
                    <p role="status" className="text-sm text-muted-foreground">
                        {notice}
                    </p>
                )}
                {details ? (
                    <div className="space-y-4">
                        <p className="text-sm">
                            {current
                                ? `${current.account.name} · ${current.account.email} · ${current.access_enabled ? 'Habilitado' : 'Deshabilitado'}`
                                : 'Sin vínculo'}
                        </p>
                        {actions.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No hay operaciones disponibles para esta ficha.
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {actions.map((item) => (
                                <Button
                                    key={item}
                                    type="button"
                                    variant={
                                        item === action ? 'default' : 'outline'
                                    }
                                    disabled={searching || form.processing}
                                    onClick={() => {
                                        setAction(item);
                                        setEmail('');
                                        setCandidate(null);
                                        setNotice('');
                                        form.reset();
                                        form.clearErrors();
                                    }}
                                >
                                    {labels[item]}
                                </Button>
                            ))}
                        </div>
                        {action && (
                            <div className="grid gap-3">
                                {selecting && (
                                    <>
                                        <form
                                            className="grid gap-1"
                                            onSubmit={(event) => {
                                                event.preventDefault();
                                                void search();
                                            }}
                                        >
                                            <label className="grid gap-1 text-sm">
                                                Correo verificado con la ficha
                                                <Input
                                                    type="email"
                                                    value={email}
                                                    disabled={searching}
                                                    required
                                                    onChange={(event) => {
                                                        setEmail(
                                                            event.target.value,
                                                        );
                                                        setCandidate(null);
                                                    }}
                                                />
                                            </label>
                                            <p className="text-xs text-muted-foreground">
                                                Comprueba la correspondencia con
                                                el listado institucional o
                                                mediante verificación manual
                                                antes de confirmar.
                                            </p>
                                            <Button
                                                variant="outline"
                                                type="submit"
                                                disabled={
                                                    searching || !email.trim()
                                                }
                                            >
                                                Buscar cuenta
                                            </Button>
                                        </form>
                                        {candidate && (
                                            <p className="rounded-md border p-3 text-sm">
                                                {candidate.name} ·{' '}
                                                {candidate.email}
                                            </p>
                                        )}
                                    </>
                                )}
                                <label className="grid gap-1 text-sm">
                                    Motivo
                                    <Input
                                        value={form.data.reason}
                                        onChange={(event) =>
                                            form.setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={500}
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    Referencia de la evidencia institucional
                                    <Input
                                        value={form.data.evidence}
                                        onChange={(event) =>
                                            form.setData(
                                                'evidence',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={500}
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    ID de quien decidió (si fue otra persona)
                                    <Input
                                        inputMode="numeric"
                                        value={form.data.decided_by}
                                        onChange={(event) =>
                                            form.setData(
                                                'decided_by',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                {Object.values(form.errors).map((error) => (
                                    <p
                                        key={error}
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {error}
                                    </p>
                                ))}
                                <Button
                                    disabled={
                                        form.processing ||
                                        !form.data.reason.trim() ||
                                        !form.data.evidence.trim() ||
                                        (selecting && !candidate)
                                    }
                                    onClick={() => setConfirm(true)}
                                >
                                    Revisar y confirmar
                                </Button>
                            </div>
                        )}
                    </div>
                ) : (
                    !notice && (
                        <p role="status" className="text-sm">
                            Consultando vínculo…
                        </p>
                    )
                )}
                {action && (
                    <ConfirmationDialog
                        open={confirm}
                        onOpenChange={(open) => {
                            if (!form.processing) {
                                setConfirm(open);
                            }
                        }}
                        title={labels[action]}
                        description={
                            action === 'correct'
                                ? `Se terminará la asociación con ${current?.account.email} y el vínculo con ${candidate?.email} quedará deshabilitado.`
                                : `Confirma la decisión registrada para ${candidate?.email ?? current?.account.email}.`
                        }
                        variant={
                            action === 'suspend' || action === 'correct'
                                ? 'destructive'
                                : 'default'
                        }
                        onConfirm={apply}
                        loading={form.processing}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
