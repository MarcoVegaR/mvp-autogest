import {
    Combobox,
    ComboboxButton,
    ComboboxInput,
    ComboboxOption,
    ComboboxOptions,
    Label,
} from '@headlessui/react';
import { Form, Head, Link } from '@inertiajs/react';
import {
    BriefcaseBusiness,
    Check,
    ChevronsUpDown,
    Eye,
    FileSignature,
    Files,
    Layers3,
    MoreHorizontal,
    Search,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { PageHeader } from '@/components/system/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { LaravelPagination } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { formatSigaIdentifier, formatSigaText } from '@/lib/siga-display';
import { index, show } from '@/routes/payroll/employees';
import type { PaginatedData } from '@/types';
import {
    accountLabel,
    calendarDate,
    presenceLabels,
    scopeLabels,
    syncDate,
} from './employee';
import type { Choice, Employee, Filters } from './employee';
import { ManageLink } from './manage-link';

const filterLabels = {
    unit: 'Adscripción',
    type: 'Situación laboral',
} as const;
type FilterKey = keyof typeof filterLabels;
const filterKeys = Object.keys(filterLabels) as FilterKey[];
const resultCount = new Intl.NumberFormat('es-VE');
const summaryMetrics = {
    total: { label: 'Total de fichas', icon: Files },
    fixed: { label: 'Personal fijo', icon: BriefcaseBusiness },
    contracted: { label: 'Personal contratado', icon: FileSignature },
    other: { label: 'Otras situaciones laborales', icon: Layers3 },
} as const;
type SummaryMetric = keyof typeof summaryMetrics;
const employmentStatuses: Record<string, string> = {
    AC: 'Personal fijo',
    CT: 'Contratado',
    JU: 'Jubilado',
    PE: 'Pensionado',
    PS: 'Sobreviviente',
};

type Props = {
    canManageLink: boolean;
    employees: PaginatedData<Employee>;
    filters: Filters;
    options: Record<FilterKey, Choice[]>;
    summary: Record<SummaryMetric, number>;
    lastApplied: string | null;
};

function filterText(key: FilterKey, label: string) {
    if (key === 'unit') {
        return formatSigaText(label, 'title');
    }

    return label;
}

function searchText(value: string) {
    return value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

function DirectoryFilterCombo({
    filter,
    choices,
    initial,
}: {
    filter: FilterKey;
    choices: Choice[];
    initial?: string[];
}) {
    const [selected, setSelected] = useState(initial ?? []);
    const [query, setQuery] = useState('');
    const selectionChanged =
        selected.length !== (initial?.length ?? 0) ||
        selected.some((value) => !initial?.includes(value));
    const labels = useMemo(() => {
        const labels = new Map(
            choices.map(({ value, label }) => [
                value,
                filterText(filter, label),
            ]),
        );

        for (const value of selected) {
            if (!labels.has(value)) {
                labels.set(
                    value,
                    filterText(filter, value.replace(/^(code|name):/, '')),
                );
            }
        }

        return labels;
    }, [choices, filter, selected]);

    const search = searchText(query.trim());
    const normalizedChoices = useMemo(
        () =>
            [...labels].map(([value, label]) => ({
                value,
                label,
                search: searchText(`${label} ${value}`),
            })),
        [labels],
    );
    const matches = normalizedChoices.filter(({ search: text }) =>
        text.includes(search),
    );
    const visibleMatches = matches.slice(0, 50);

    return (
        <Combobox
            as="div"
            className="grid min-w-0 content-start gap-1.5"
            multiple
            value={selected}
            onChange={setSelected}
            onClose={() => setQuery('')}
            name={filter}
            disabled={labels.size === 0}
        >
            <Label className="sr-only">{filterLabels[filter]}</Label>
            <div className="relative">
                <ComboboxInput
                    as={Input}
                    className="h-9 pr-9 placeholder:text-sm placeholder:text-foreground/80"
                    placeholder={
                        selected.length
                            ? `${filterLabels[filter]} (${selected.length})`
                            : filterLabels[filter]
                    }
                    onChange={(event) => setQuery(event.target.value)}
                />
                <ComboboxButton
                    type="button"
                    aria-label={`Ver opciones de ${filterLabels[filter]}`}
                    className="absolute inset-y-0 right-0 flex items-center rounded-r-md px-2 text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <ChevronsUpDown aria-hidden="true" className="size-4" />
                </ComboboxButton>
            </div>
            <ComboboxOptions
                anchor={{ to: 'bottom start', gap: 4 }}
                modal={false}
                className="z-50 max-h-64 w-(--input-width) overflow-y-auto rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-md"
            >
                {matches.length === 0 && (
                    <div
                        role="presentation"
                        className="px-2 py-1.5 text-muted-foreground"
                    >
                        Sin coincidencias
                    </div>
                )}
                {matches.length > visibleMatches.length && (
                    <div
                        role="presentation"
                        className="px-2 py-1.5 text-xs text-muted-foreground"
                    >
                        Escribe para afinar entre {matches.length} opciones.
                    </div>
                )}
                {visibleMatches.map(({ value, label }) => (
                    <ComboboxOption
                        key={value}
                        value={value}
                        className="group flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 data-focus:bg-accent data-focus:text-accent-foreground"
                    >
                        <Check
                            aria-hidden="true"
                            className="invisible size-4 shrink-0 group-data-selected:visible"
                        />
                        <span className="wrap-anywhere">{label}</span>
                    </ComboboxOption>
                ))}
            </ComboboxOptions>
            {selectionChanged && selected.length > 0 && (
                <div className="flex flex-wrap gap-1">
                    {selected.map((value) => (
                        <button
                            type="button"
                            key={value}
                            aria-label={`Quitar ${labels.get(value)}`}
                            onClick={() =>
                                setSelected(
                                    selected.filter((item) => item !== value),
                                )
                            }
                            className="max-w-full cursor-pointer rounded-md border bg-muted px-2 py-0.5 text-left text-xs wrap-anywhere hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            {labels.get(value)}{' '}
                            <span aria-hidden="true">×</span>
                        </button>
                    ))}
                </div>
            )}
        </Combobox>
    );
}

function EmployeeDirectoryFilters({
    filters,
    options,
}: Pick<Props, 'filters' | 'options'>) {
    const scope = filters.scope ?? 'all';
    const active = filterKeys.filter((key) => filters[key]?.length);
    const hasUnconfirmedLocationFilter = Boolean(filters.location_unconfirmed);
    const hasDashboardLocationFilter = Boolean(
        filters.location_direction || filters.location_node,
    );
    const activeFilterCount =
        active.length +
        Number(hasUnconfirmedLocationFilter) +
        Number(hasDashboardLocationFilter) +
        Number(Boolean(filters.status?.length));
    const removableQuery = (without: keyof Filters) => {
        const query = { ...filters };
        delete query.page;
        delete query[without];

        return query;
    };

    return (
        <Form
            key={JSON.stringify(filters)}
            action={index.url()}
            method="get"
            options={{
                preserveScroll: true,
                only: ['employees', 'filters', 'summary'],
            }}
            className="border-b px-3 py-3 sm:px-4"
        >
            {({ processing, errors }) => (
                <div className="space-y-3">
                    <input type="hidden" name="scope" value={scope} />
                    {filters.status?.map((status) => (
                        <input
                            key={status}
                            type="hidden"
                            name="status[]"
                            value={status}
                        />
                    ))}
                    {filters.location_node && (
                        <input
                            type="hidden"
                            name="location_node"
                            value={filters.location_node}
                        />
                    )}
                    {filters.location_direction && (
                        <input
                            type="hidden"
                            name="location_direction"
                            value={filters.location_direction}
                        />
                    )}
                    {filters.location_direct && (
                        <input type="hidden" name="location_direct" value="1" />
                    )}
                    {hasUnconfirmedLocationFilter && (
                        <input
                            type="hidden"
                            name="location_unconfirmed"
                            value="1"
                        />
                    )}
                    <div className="grid items-start gap-2 @min-[22rem]:grid-cols-2 @min-[49rem]:grid-cols-[minmax(14rem,1fr)_minmax(12rem,0.7fr)_minmax(11rem,0.6fr)_auto]">
                        <div className="relative @min-[22rem]:col-span-2 @min-[49rem]:col-span-1">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                name="search"
                                type="search"
                                aria-label="Buscar por nombre, cédula o expediente"
                                defaultValue={filters.search}
                                maxLength={120}
                                placeholder="Nombre, cédula o expediente"
                                className="h-9 pl-9 placeholder:text-sm"
                            />
                        </div>
                        {filterKeys.map((key) => (
                            <DirectoryFilterCombo
                                key={key}
                                filter={key}
                                choices={options[key]}
                                initial={filters[key]}
                            />
                        ))}
                        <Button
                            type="submit"
                            disabled={processing}
                            className="w-fit"
                        >
                            Aplicar
                        </Button>
                    </div>
                    {(filters.search || activeFilterCount > 0) && (
                        <div
                            aria-label="Filtros aplicados"
                            className="flex flex-wrap items-center gap-2"
                        >
                            {filters.status?.map((status) => (
                                <Link
                                    key={status}
                                    href={index.url({
                                        query: removableQuery('status'),
                                    })}
                                    only={['employees', 'filters', 'summary']}
                                    className="rounded-md border bg-muted px-2 py-1 text-xs hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    {employmentStatuses[status] ??
                                        `Código SIGA ${status}`}{' '}
                                    ×
                                </Link>
                            ))}
                            {hasDashboardLocationFilter && (
                                <Link
                                    href={index.url({
                                        query: {
                                            ...removableQuery(
                                                'location_direction',
                                            ),
                                            location_node: undefined,
                                            location_direct: undefined,
                                        },
                                    })}
                                    only={['employees', 'filters', 'summary']}
                                    className="rounded-md border bg-muted px-2 py-1 text-xs hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    Ubicación del dashboard ×
                                </Link>
                            )}
                            {hasUnconfirmedLocationFilter && (
                                <Link
                                    href={index.url({
                                        query: removableQuery(
                                            'location_unconfirmed',
                                        ),
                                    })}
                                    only={['employees', 'filters', 'summary']}
                                    className="rounded-md border bg-muted px-2 py-1 text-xs hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    Sin dirección confirmada ×
                                </Link>
                            )}
                            {active.map((key) =>
                                filters[key]?.map((value) => (
                                    <Link
                                        key={`${key}-${value}`}
                                        href={index.url({
                                            query: {
                                                ...removableQuery(key),
                                                [key]: filters[key]?.filter(
                                                    (item) => item !== value,
                                                ),
                                            },
                                        })}
                                        only={[
                                            'employees',
                                            'filters',
                                            'summary',
                                        ]}
                                        className="rounded-md border bg-muted px-2 py-1 text-xs hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        {filterLabels[key]}:{' '}
                                        {filterText(
                                            key,
                                            options[key].find(
                                                (choice) =>
                                                    choice.value === value,
                                            )?.label ??
                                                value.replace(
                                                    /^(code|name):/,
                                                    '',
                                                ),
                                        )}{' '}
                                        ×
                                    </Link>
                                )),
                            )}
                            <Link
                                href={index.url({ query: { scope } })}
                                only={['employees', 'filters', 'summary']}
                                className="rounded-sm px-1 py-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                Limpiar todo
                            </Link>
                        </div>
                    )}
                    {Object.values(errors).length > 0 && (
                        <p role="alert" className="text-sm text-destructive">
                            {Object.values(errors).join(' ')}
                        </p>
                    )}
                </div>
            )}
        </Form>
    );
}

function EmploymentAssignment({ employee }: { employee: Employee }) {
    if (employee.ambiguous_position || !employee.unit) {
        return (
            <p className="text-muted-foreground">
                {employee.ambiguous_position
                    ? 'Puesto principal por confirmar'
                    : 'Unidad de adscripción no informada'}
            </p>
        );
    }

    return (
        <p className="line-clamp-2 wrap-anywhere" title={employee.unit}>
            {formatSigaText(employee.unit)}
        </p>
    );
}

export default function EmployeeDirectory({
    employees,
    filters,
    options,
    summary,
    lastApplied,
    canManageLink,
}: Props) {
    const [managedEmployee, setManagedEmployee] = useState<Employee | null>(
        null,
    );
    const scope = filters.scope ?? 'all';
    const filtered =
        filters.search ||
        filterKeys.some((key) => filters[key]?.length) ||
        filters.status?.length ||
        filters.location_node ||
        filters.location_direction ||
        filters.location_unconfirmed;

    return (
        <AppLayout breadcrumbs={[{ title: 'Empleados', href: index.url() }]}>
            <Head title="Directorio de empleados" />
            <div className="@container mx-auto w-full max-w-7xl space-y-4 px-3 py-4 sm:px-6 sm:py-5">
                <PageHeader
                    title="Directorio de empleados"
                    className="gap-1"
                    actions={
                        <div className="text-xs text-muted-foreground sm:text-right">
                            <p>Última carga válida</p>
                            {lastApplied ? (
                                <time
                                    className="font-medium text-foreground"
                                    dateTime={lastApplied}
                                >
                                    {syncDate(lastApplied)}
                                </time>
                            ) : (
                                syncDate(lastApplied)
                            )}
                        </div>
                    }
                />
                <dl
                    aria-label={`Resumen: ${scopeLabels[scope]}`}
                    className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border/70 bg-border/70 @min-[45rem]:grid-cols-4"
                >
                    {(Object.keys(summaryMetrics) as SummaryMetric[]).map(
                        (key) => {
                            const { label, icon: Icon } = summaryMetrics[key];

                            return (
                                <div
                                    key={key}
                                    className="group flex min-w-0 flex-col-reverse justify-end gap-1.5 bg-card px-3 py-3 sm:px-4"
                                >
                                    <dt className="text-xs leading-4 text-muted-foreground group-first:font-medium group-first:text-foreground">
                                        {label}
                                    </dt>
                                    <dd className="flex items-center justify-between gap-2 text-2xl leading-7 font-semibold tracking-tight tabular-nums">
                                        {resultCount.format(summary[key])}
                                        <span className="grid size-7 shrink-0 place-items-center rounded-md bg-muted/65 text-muted-foreground group-first:bg-primary/10 group-first:text-primary">
                                            <Icon
                                                aria-hidden="true"
                                                className="size-4"
                                                strokeWidth={1.6}
                                            />
                                        </span>
                                    </dd>
                                </div>
                            );
                        },
                    )}
                </dl>
                <Card className="@container gap-0 overflow-hidden py-0 shadow-none">
                    <EmployeeDirectoryFilters
                        filters={filters}
                        options={options}
                    />
                    <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b px-3 py-2 sm:px-4">
                        <h2
                            id="employee-directory"
                            className="text-sm font-medium"
                        >
                            {scopeLabels[scope]}
                        </h2>
                        <span
                            role="status"
                            className="text-xs text-muted-foreground tabular-nums"
                        >
                            {resultCount.format(employees.total)}{' '}
                            {employees.total === 1 ? 'resultado' : 'resultados'}
                        </span>
                    </div>
                    {employees.data.length === 0 ? (
                        <EmptyState
                            className="px-4 py-10"
                            title={
                                filtered
                                    ? 'No se encontraron fichas'
                                    : 'No hay fichas en este alcance'
                            }
                            description={
                                filtered
                                    ? 'Ajusta la búsqueda o limpia los filtros.'
                                    : scope === 'portal'
                                      ? 'El padrón requiere una categoría habilitada y al menos un recibo publicable.'
                                      : 'Consulta otro alcance o revisa la última carga válida de Empleados.'
                            }
                        />
                    ) : (
                        <>
                            <Table
                                role="table"
                                aria-labelledby="employee-directory"
                                className="@max-[47rem]:block @min-[47rem]:table-fixed"
                            >
                                <TableHeader
                                    role="rowgroup"
                                    className="bg-muted/50 @max-[47rem]:sr-only"
                                >
                                    <TableRow role="row">
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-[25%]"
                                        >
                                            Empleado
                                        </TableHead>
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-[26%]"
                                        >
                                            Adscripción laboral
                                        </TableHead>
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-[16%]"
                                        >
                                            Fecha de ingreso
                                        </TableHead>
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-[18%]"
                                        >
                                            Situación laboral
                                        </TableHead>
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-[15%]"
                                        >
                                            Vínculo
                                        </TableHead>
                                        <TableHead
                                            role="columnheader"
                                            scope="col"
                                            className="w-28 text-right"
                                        >
                                            Acciones
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody
                                    role="rowgroup"
                                    className="@max-[47rem]:block"
                                >
                                    {employees.data.map((employee) => (
                                        <TableRow
                                            key={employee.id}
                                            role="row"
                                            className="border-border/70 hover:bg-muted/35 @max-[47rem]:relative @max-[47rem]:grid @max-[47rem]:grid-cols-2 @max-[47rem]:gap-x-3 @max-[47rem]:gap-y-2 @max-[47rem]:p-3 [&>td]:align-top @max-[47rem]:[&>td]:p-0 @min-[47rem]:[&>td]:py-3"
                                        >
                                            <TableCell
                                                role="cell"
                                                className="wrap-anywhere @max-[47rem]:col-span-2 @max-[47rem]:pr-24!"
                                            >
                                                <p className="leading-5 font-semibold">
                                                    {employee.name
                                                        ? formatSigaText(
                                                              employee.name,
                                                          )
                                                        : 'Nombre no informado'}
                                                </p>
                                                <p className="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                                    {employee.national_id
                                                        ? `C.I. ${formatSigaIdentifier(employee.national_id)}`
                                                        : 'Cédula no informada'}
                                                    {employee.historical_only &&
                                                        ' · Solo histórico'}
                                                </p>
                                            </TableCell>
                                            <TableCell
                                                role="cell"
                                                className="@max-[47rem]:col-span-2"
                                            >
                                                <span
                                                    className="block text-xs text-muted-foreground @min-[47rem]:hidden"
                                                    aria-hidden="true"
                                                >
                                                    Adscripción laboral
                                                </span>
                                                <EmploymentAssignment
                                                    employee={employee}
                                                />
                                            </TableCell>
                                            <TableCell
                                                role="cell"
                                                className="text-muted-foreground tabular-nums"
                                            >
                                                <span
                                                    className="block text-xs @min-[47rem]:hidden"
                                                    aria-hidden="true"
                                                >
                                                    Fecha de ingreso
                                                </span>
                                                {employee.hire_date ? (
                                                    <time
                                                        dateTime={
                                                            employee.hire_date
                                                        }
                                                    >
                                                        {calendarDate(
                                                            employee.hire_date,
                                                        )}
                                                    </time>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        {calendarDate(null)}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell role="cell">
                                                <span
                                                    className="block text-xs text-muted-foreground @min-[47rem]:hidden"
                                                    aria-hidden="true"
                                                >
                                                    Situación laboral
                                                </span>
                                                <span
                                                    className={
                                                        employee.employee_type
                                                            ? 'font-medium'
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    {employee.employee_type ??
                                                        'Sin homologar'}
                                                </span>
                                                {!employee.employee_type && (
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        SIGA:{' '}
                                                        {employee.employment_status ??
                                                            'No informado'}
                                                    </p>
                                                )}
                                                {employee.contract_unconfirmed && (
                                                    <p className="mt-1 border-l border-border pl-2 text-xs leading-4 text-muted-foreground">
                                                        Vigencia por confirmar
                                                    </p>
                                                )}
                                                {employee.presence !==
                                                    'observed' && (
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {
                                                            presenceLabels[
                                                                employee
                                                                    .presence
                                                            ]
                                                        }
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                role="cell"
                                                className="@max-[47rem]:col-span-2"
                                            >
                                                <span className="inline-flex items-center gap-2 font-medium">
                                                    <span
                                                        aria-hidden="true"
                                                        className={
                                                            employee.link
                                                                ? 'size-1.5 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400'
                                                                : 'size-1.5 shrink-0 rounded-full bg-muted-foreground/65'
                                                        }
                                                    />
                                                    {employee.link
                                                        ? 'Vinculado'
                                                        : 'Sin vínculo'}
                                                </span>
                                                {employee.link && (
                                                    <p className="mt-0.5 pl-3.5 text-xs text-muted-foreground">
                                                        {accountLabel(employee)}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                role="cell"
                                                className="text-right @max-[47rem]:absolute @max-[47rem]:top-2 @max-[47rem]:right-2 @min-[47rem]:py-1.5!"
                                            >
                                                <div className="flex justify-end">
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                asChild
                                                                variant="ghost"
                                                                size="icon"
                                                                className="size-10 text-muted-foreground hover:text-foreground"
                                                            >
                                                                <Link
                                                                    href={show.url(
                                                                        employee.id,
                                                                        {
                                                                            query: filters,
                                                                        },
                                                                    )}
                                                                    aria-label={`Ver ficha: ${employee.name ? formatSigaText(employee.name) : 'Nombre no informado'}`}
                                                                >
                                                                    <Eye aria-hidden="true" />
                                                                </Link>
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            Ver ficha
                                                        </TooltipContent>
                                                    </Tooltip>
                                                    {(employee.actions.length >
                                                        0 ||
                                                        canManageLink) && (
                                                        <DropdownMenu>
                                                            <DropdownMenuTrigger
                                                                asChild
                                                            >
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="size-10 text-muted-foreground hover:text-foreground"
                                                                    aria-label={`Acciones: ${employee.name ?? 'ficha'}`}
                                                                >
                                                                    <MoreHorizontal aria-hidden="true" />
                                                                </Button>
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent align="end">
                                                                {canManageLink && (
                                                                    <DropdownMenuItem
                                                                        onSelect={() =>
                                                                            setManagedEmployee(
                                                                                employee,
                                                                            )
                                                                        }
                                                                    >
                                                                        Gestionar
                                                                        vínculo
                                                                    </DropdownMenuItem>
                                                                )}
                                                                {employee.actions.map(
                                                                    ({
                                                                        href,
                                                                        label,
                                                                    }) => (
                                                                        <DropdownMenuItem
                                                                            asChild
                                                                            key={
                                                                                href
                                                                            }
                                                                        >
                                                                            <Link
                                                                                href={
                                                                                    href
                                                                                }
                                                                            >
                                                                                {
                                                                                    label
                                                                                }
                                                                            </Link>
                                                                        </DropdownMenuItem>
                                                                    ),
                                                                )}
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <LaravelPagination
                                links={employees.links}
                                from={employees.from}
                                to={employees.to}
                                total={employees.total}
                                only={['employees', 'filters', 'summary']}
                                className="border-t px-3 py-3 sm:px-4"
                            />
                        </>
                    )}
                </Card>
                {managedEmployee && (
                    <ManageLink
                        employee={managedEmployee}
                        onClose={() => setManagedEmployee(null)}
                    />
                )}
            </div>
        </AppLayout>
    );
}
