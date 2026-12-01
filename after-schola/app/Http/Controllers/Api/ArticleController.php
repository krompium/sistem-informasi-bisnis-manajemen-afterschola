<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Public SEO Blog (/blog) & Management CMS CRUD for educational articles. */
class ArticleController extends Controller
{
    public function publicIndex(Request $request): JsonResponse
    {
        $query = Article::published()->with('author:id,name')->orderByDesc('published_at')->latest('id');
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($q = trim((string) $request->query('search', ''))) {
            $like = '%'.$q.'%';
            $query->where(fn ($sub) => $sub->where('title', 'like', $like)->orWhere('excerpt', 'like', $like));
        }

        return response()->json([
            'data' => $query->limit(50)->get()->map(fn (Article $a) => $this->serialize($a, false))->values(),
            'meta' => ['categories' => Article::CATEGORIES],
        ]);
    }

    public function publicShow(string $slug): JsonResponse
    {
        $article = Article::published()->where('slug', $slug)->with('author:id,name')->firstOrFail();

        return response()->json(['data' => $this->serialize($article, true)]);
    }

    public function index(): JsonResponse
    {
        $items = Article::with('author:id,name')->latest('id')->limit(100)->get()
            ->map(fn (Article $a) => $this->serialize($a, true))->values();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category' => ['required', Rule::in(Article::CATEGORIES)],
            'excerpt' => ['required', 'string', 'max:400'],
            'content' => ['required', 'string', 'max:20000'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'cover_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'read_minutes' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'status' => ['required', Rule::in(Article::STATUSES)],
        ]);

        if ($cover = $request->file('cover_image')) {
            $data['cover_image_path'] = $cover->storeAs('article-covers', 'art-'.Str::uuid().'.'.$cover->extension(), 'public');
        }
        unset($data['cover_image']);
        if (empty($data['read_minutes'])) {
            $words = str_word_count(strip_tags((string) ($data['content'] ?? '')));
            $data['read_minutes'] = max(1, min(60, (int) ceil($words / 200)));
        }

        $slug = Str::slug($data['title']).'-'.Str::lower(Str::random(5));
        $article = Article::create([
            ...$data,
            'slug' => $slug,
            'published_at' => $data['status'] === 'published' ? now() : null,
            'author_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->serialize($article->load('author:id,name'), true)], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'category' => ['sometimes', 'required', Rule::in(Article::CATEGORIES)],
            'excerpt' => ['sometimes', 'required', 'string', 'max:400'],
            'content' => ['sometimes', 'required', 'string', 'max:20000'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'read_minutes' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'status' => ['sometimes', 'required', Rule::in(Article::STATUSES)],
        ]);

        if (($data['status'] ?? null) === 'published' && ! $article->published_at) {
            $data['published_at'] = now();
        }
        $article->update($data);

        return response()->json(['data' => $this->serialize($article->fresh()->load('author:id,name'), true)]);
    }

    public function destroy(Article $article)
    {
        $article->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function serialize(Article $a, bool $withBody): array
    {
        return [
            'id' => $a->id,
            'slug' => $a->slug,
            'title' => $a->title,
            'category' => $a->category,
            'excerpt' => $a->excerpt,
            'content' => $withBody ? $a->content : null,
            'cover_image_url' => $a->cover_image_path ? Storage::disk('public')->url($a->cover_image_path) : $a->cover_image_url,
            'read_minutes' => $a->read_minutes,
            'status' => $a->status,
            'author' => $a->author?->name ?? 'Tim Akademik After Schola',
            'published_at' => $a->published_at?->toDateString(),
        ];
    }
}
