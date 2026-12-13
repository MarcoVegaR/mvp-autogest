<?php

namespace App\Http\Controllers;

use App\Support\Help\HelpCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HelpController extends Controller
{
    public function __construct(private readonly HelpCatalog $catalog) {}

    public function index(Request $request): Response
    {
        $category = $request->string('category')->trim()->toString();
        $selectedCategory = $category !== '' ? $category : null;
        $categories = $this->catalog->categories($selectedCategory);

        if ($this->isWorkerOnly($request)) {
            $categories = array_values(array_filter(
                $categories,
                fn (array $helpCategory): bool => $helpCategory['key'] === 'trabajadores',
            ));
        } elseif ($this->isHumanResourcesOnly($request)) {
            $categories = array_values(array_filter(
                $categories,
                fn (array $helpCategory): bool => $helpCategory['key'] === 'talento-humano',
            ));
        }

        return Inertia::render('help/index', [
            'categories' => $categories,
            'workerOnly' => $this->isWorkerOnly($request),
            'humanResources' => $this->isHumanResourcesOnly($request),
            'filters' => [
                'category' => $selectedCategory,
            ],
            'breadcrumbs' => [
                ['title' => 'Ayuda', 'href' => route('help.index', absolute: false)],
            ],
        ]);
    }

    public function show(Request $request, string $category, string $slug): Response
    {
        abort_if($this->isWorkerOnly($request) && $category !== 'trabajadores', 404);
        abort_if($this->isHumanResourcesOnly($request) && $category !== 'talento-humano', 404);

        $article = $this->catalog->article($category, $slug);

        abort_if($article === null, 404);

        return Inertia::render('help/show', [
            'article' => $article,
            'categoryArticles' => $this->catalog->summariesForCategory($category),
            'breadcrumbs' => [
                ['title' => 'Ayuda', 'href' => route('help.index', absolute: false)],
                ['title' => $article['category_label'], 'href' => route('help.index', ['category' => $category], absolute: false)],
                ['title' => $article['title']],
            ],
        ]);
    }

    private function isWorkerOnly(Request $request): bool
    {
        $user = $request->user();

        return $user?->hasRole('trabajador') === true
            && ! $user->can('system.users.view')
            && ! $user->can('payroll.employees.view');
    }

    private function isHumanResourcesOnly(Request $request): bool
    {
        $user = $request->user();

        return $user?->can('payroll.employees.view') === true
            && ! $user->can('system.users.view');
    }
}
