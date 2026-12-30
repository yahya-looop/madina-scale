<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\UserGuideArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserGuideController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $developer = app(\App\Services\AuthorizationService::class)->isDeveloper($user);
        $roles = $user->roles()->where('roles.is_active', true)->get(['roles.id', 'roles.name', 'roles.slug']);

        $articles = UserGuideArticle::query()
            ->with('roles:id,name,slug')
            ->when(! $developer, function ($query) use ($roles): void {
                $query->where('status', 'published')
                    ->whereHas('roles', fn ($roleQuery) => $roleQuery->whereIn('roles.id', $roles->pluck('id')));
            })
            ->orderBy('chapter')->orderBy('sort_order')->orderBy('title')
            ->get()
            ->map(fn (UserGuideArticle $article): array => $this->present($article, $developer));

        return Inertia::render('UserGuide/Index', [
            'articles' => $articles,
            'userRoles' => $roles->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name]),
            'isDeveloper' => $developer,
        ]);
    }

    public function manage(Request $request): Response
    {
        abort_unless(app(\App\Services\AuthorizationService::class)->isDeveloper($request->user()), 403);
        return Inertia::render('Developer/UserGuide', [
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(app(\App\Services\AuthorizationService::class)->isDeveloper($request->user()), 403);
        return response()->json(['data' => UserGuideArticle::with('roles:id,name,slug')->orderBy('chapter')->orderBy('sort_order')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(app(\App\Services\AuthorizationService::class)->isDeveloper($request->user()), 403);
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title']);
        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;
        $data['search_text'] = $this->searchText($data);
        $data['published_at'] = $data['status'] === 'published' ? now() : null;
        $roleIds = $data['role_ids'];
        unset($data['role_ids']);

        $article = UserGuideArticle::create($data);
        $article->roles()->sync($roleIds);
        $this->snapshot($article, $request->user()->id);

        return response()->json(['data' => $article->load('roles:id,name,slug'), 'message' => 'Guide created.'], 201);
    }

    public function update(Request $request, UserGuideArticle $article): JsonResponse
    {
        abort_unless(app(\App\Services\AuthorizationService::class)->isDeveloper($request->user()), 403);
        $data = $this->validated($request, $article);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title'], $article->id);
        $data['updated_by'] = $request->user()->id;
        $data['search_text'] = $this->searchText($data);
        $data['published_at'] = $data['status'] === 'published' ? ($article->published_at ?? now()) : null;
        $roleIds = $data['role_ids'];
        unset($data['role_ids']);

        $article->update($data);
        $article->roles()->sync($roleIds);
        $this->snapshot($article, $request->user()->id);

        return response()->json(['data' => $article->load('roles:id,name,slug'), 'message' => 'Guide updated.']);
    }

    public function destroy(Request $request, UserGuideArticle $article): JsonResponse
    {
        abort_unless(app(\App\Services\AuthorizationService::class)->isDeveloper($request->user()), 403);
        $article->delete();
        return response()->json(['message' => 'Guide deleted.']);
    }

    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $developer = app(\App\Services\AuthorizationService::class)->isDeveloper($user);
        $roleIds = $user->roles()->where('roles.is_active', true)->pluck('roles.id');
        $term = trim((string) $request->query('q', ''));

        $query = UserGuideArticle::query()->with('roles:id,name,slug')
            ->when(! $developer, fn ($q) => $q->where('status', 'published')
                ->whereHas('roles', fn ($r) => $r->whereIn('roles.id', $roleIds)));
        if ($term !== '') {
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('excerpt', 'like', "%{$term}%")
                    ->orWhere('search_text', 'like', "%{$term}%");
            });
        }
        return response()->json(['data' => $query->orderBy('chapter')->orderBy('sort_order')->limit(50)->get()
            ->map(fn (UserGuideArticle $article): array => $this->present($article, $developer))]);
    }

    private function validated(Request $request, ?UserGuideArticle $article = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:200', Rule::unique('user_guide_articles', 'slug')->ignore($article?->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'chapter' => ['required', 'string', 'max:160'],
            'menu_label' => ['nullable', 'string', 'max:160'],
            'menu_path' => ['nullable', 'string', 'max:255'],
            'blocks' => ['required', 'array', 'min:1'],
            'blocks.*.type' => ['required', Rule::in(['paragraph', 'heading', 'list', 'step', 'callout', 'quote'])],
            'blocks.*.text' => ['nullable', 'string', 'max:12000'],
            'blocks.*.items' => ['nullable', 'array'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'estimated_read_minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
            'status' => ['required', Rule::in(['draft', 'published', 'archived'])],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);
    }

    private function uniqueSlug(string $value, ?int $ignore = null): string
    {
        $base = Str::slug($value) ?: 'guide';
        $slug = $base;
        $suffix = 2;
        while (UserGuideArticle::query()->where('slug', $slug)->when($ignore !== null, fn ($q) => $q->where('id', '!=', $ignore))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }

    private function searchText(array $data): string
    {
        $parts = [$data['title'] ?? '', $data['excerpt'] ?? '', $data['chapter'] ?? '', $data['menu_label'] ?? ''];
        foreach ($data['blocks'] ?? [] as $block) {
            $parts[] = $block['text'] ?? '';
            $parts = array_merge($parts, $block['items'] ?? []);
        }
        return Str::limit(implode(' ', $parts), 60000, '');
    }

    private function snapshot(UserGuideArticle $article, int $userId): void
    {
        $article->revisions()->create([
            'edited_by' => $userId,
            'snapshot' => $article->fresh()->load('roles:id,name,slug')->toArray(),
        ]);
    }

    private function present(UserGuideArticle $article, bool $developer): array
    {
        return [
            'id' => $article->id, 'title' => $article->title, 'slug' => $article->slug,
            'excerpt' => $article->excerpt, 'chapter' => $article->chapter,
            'menu_label' => $article->menu_label, 'menu_path' => $article->menu_path,
            'blocks' => $article->blocks, 'sort_order' => $article->sort_order,
            'estimated_read_minutes' => $article->estimated_read_minutes,
            'status' => $developer ? $article->status : 'published',
            'roles' => $article->roles->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name]),
        ];
    }
}
