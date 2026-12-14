<?php

namespace App\Http\Middleware;

use App\Services\Payroll\EmployeeAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->routeIs('payroll.documents.verify')) {
            Inertia::flushShared();

            return [];
        }

        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'permissions' => $user?->getAllPermissions()->pluck('name')->all() ?? [],
            ],
            'copilot' => [
                'enabled' => (bool) config('ai-copilot.enabled'),
                'module_enabled' => (bool) config('ai-copilot.modules.users.enabled'),
                'channel_enabled' => (bool) config('ai-copilot.channels.web.enabled'),
                'can_view' => (bool) $user?->can('system.users-copilot.view'),
                'can_execute' => (bool) $user?->can('system.users-copilot.execute'),
            ],
            'flash' => Inertia::always([
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
                'warning' => $request->session()->get('warning'),
            ]),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'ui' => [
                'locale' => app()->getLocale(),
                'branding' => [
                    'application' => 'Autogestión',
                    'company' => 'Alcaldía de Chacao',
                    'footerSubtitle' => 'Portal de autogestión',
                    'shellTagline' => 'Portal de servicios al trabajador',
                    'mobileBlurb' => 'Servicios digitales de la Alcaldía de Chacao.',
                ],
                'navigation' => [
                    'label' => 'Navegación',
                    'items' => [
                        [
                            'title' => 'Panel',
                            'href' => route('dashboard', absolute: false),
                            'icon' => 'layout-dashboard',
                        ],
                        ...($user?->can('system.roles.view') ? [
                            [
                                'title' => 'Roles',
                                'href' => route('system.roles.index', absolute: false),
                                'icon' => 'shield-check',
                            ],
                        ] : []),
                        ...($user?->can('system.users.view') ? [
                            [
                                'title' => 'Usuarios',
                                'href' => route('system.users.index', absolute: false),
                                'icon' => 'users',
                            ],
                        ] : []),
                        ...($user?->is_active && $user->can('payroll.sync.run') ? [
                            [
                                'title' => 'Sincronización SIGA',
                                'href' => route('system.payroll-sync.index', absolute: false),
                                'icon' => 'scroll-text',
                            ],
                        ] : []),
                        ...($user?->can('system.audit.view') ? [
                            [
                                'title' => 'Auditoría',
                                'href' => route('system.audit.index', absolute: false),
                                'icon' => 'scroll-text',
                            ],
                        ] : []),
                        ...($user?->is_active && $user->can('payroll.employees.view') ? [[
                            'title' => 'Empleados',
                            'href' => route('payroll.employees.index', absolute: false),
                            'icon' => 'user-round-search',
                        ]] : []),
                        ...($user && EmployeeAccess::canViewReceipts($user) ? [[
                            'title' => 'Mis recibos',
                            'href' => route('payroll.receipts.index', absolute: false),
                            'icon' => 'receipt-text',
                        ]] : []),
                        ...($user?->hasRole('trabajador') ? [
                            ['title' => 'Mi constancia', 'href' => route('payroll.certificate', absolute: false), 'icon' => 'file-badge'],
                        ] : []),
                        ...($user && EmployeeAccess::canViewArcCertificates($user) ? [[
                            'title' => 'Mis AR-C',
                            'href' => route('payroll.arc.own', absolute: false),
                            'icon' => 'files',
                        ]] : []),
                    ],
                    'starterPromoLinksRemoved' => true,
                ],
                'settingsSection' => [
                    'title' => 'Configuración',
                    'description' => 'Administra tu perfil, seguridad y preferencias visuales',
                    'ariaLabel' => 'Configuración',
                ],
                'settingsNavigation' => [
                    [
                        'title' => 'Perfil',
                        'href' => route('profile.edit', absolute: false),
                    ],
                    [
                        'title' => 'Seguridad',
                        'href' => route('security.edit', absolute: false),
                    ],
                    [
                        'title' => 'Acceso',
                        'href' => route('settings.access', absolute: false),
                    ],
                    [
                        'title' => 'Apariencia',
                        'href' => route('appearance.edit', absolute: false),
                    ],
                ],
                'appearance' => [
                    'palette' => 'violet',
                    'defaultMode' => 'light',
                    'supportedModes' => ['light', 'dark', 'system'],
                    'labels' => [
                        'light' => 'Claro',
                        'dark' => 'Oscuro',
                        'system' => 'Sistema',
                    ],
                ],
            ],
        ];
    }
}
