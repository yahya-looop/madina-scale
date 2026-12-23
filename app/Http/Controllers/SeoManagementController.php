<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeoManagementController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $publicPages = $this->publicPagesQuery();
        $indexablePages = (clone $publicPages)->where('robots_index', true);

        $pages = CmsPage::query()
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $term = trim((string) $request->input('search'));
                $query->where(fn (Builder $match) => $match
                    ->where('title', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhere('meta_title', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')->toString()))
            ->latest('updated_at')
            ->paginate(min(max((int) $request->input('per_page', 100), 1), 100), [
                'id', 'title', 'slug', 'status', 'published_at', 'updated_at',
                'meta_title', 'meta_description', 'canonical_url', 'robots_index', 'robots_follow',
            ]);

        return response()->json([
            'stats' => [
                'total_pages' => CmsPage::query()->count(),
                'published_pages' => CmsPage::query()->where('status', 'published')->count(),
                'public_pages' => (clone $publicPages)->count(),
                'indexable_pages' => (clone $indexablePages)->count(),
                'noindex_pages' => (clone $publicPages)->where('robots_index', false)->count(),
                'missing_titles' => (clone $publicPages)->where(fn (Builder $query) => $query->whereNull('meta_title')->orWhere('meta_title', ''))->count(),
                'missing_descriptions' => (clone $publicPages)->where(fn (Builder $query) => $query->whereNull('meta_description')->orWhere('meta_description', ''))->count(),
                'last_updated_at' => CmsPage::query()->max('updated_at'),
            ],
            'pages' => $pages,
        ]);
    }

    private function publicPagesQuery(): Builder
    {
        return CmsPage::query()->where(function (Builder $query): void {
            $query->where(function (Builder $published): void {
                $published->where('status', 'published')
                    ->where(fn (Builder $date) => $date->whereNull('published_at')->orWhere('published_at', '<=', now()));
            })->orWhere(function (Builder $scheduled): void {
                $scheduled->where('status', 'scheduled')
                    ->whereNotNull('published_at')
                    ->where('published_at', '<=', now());
            });
        });
    }
}
