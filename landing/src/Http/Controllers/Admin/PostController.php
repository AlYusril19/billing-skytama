<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Landing\Http\Requests\PostRequest;
use Landing\Models\Post;
use Landing\Services\ContentService;

class PostController extends Controller
{
    public function __construct(private ContentService $content) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $category = $request->query('category');

        return view('landing::admin.posts.index', [
            'posts' => Post::query()
                ->when(array_key_exists((string) $status, Post::STATUSES), fn ($q) => $q->where('status', $status))
                ->when(array_key_exists((string) $category, Post::CATEGORIES), fn ($q) => $q->where('category', $category))
                ->orderByRaw('published_at IS NULL DESC')->orderByDesc('published_at')->orderByDesc('id')
                ->paginate(20)->withQueryString(),
            'status' => $status,
            'category' => $category,
        ]);
    }

    public function create(): View
    {
        return view('landing::admin.posts.form', ['post' => new Post(['status' => Post::STATUS_DRAFT, 'category' => 'berita'])]);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        $post = $this->content->savePost(new Post, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.posts.index')->with('success', 'Berita "'.$post->title.'" disimpan ('.Post::STATUSES[$post->status].').');
    }

    public function edit(Post $landingPost): View
    {
        return view('landing::admin.posts.form', ['post' => $landingPost]);
    }

    public function update(PostRequest $request, Post $landingPost): RedirectResponse
    {
        $this->content->savePost($landingPost, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.posts.index')->with('success', 'Berita diperbarui.');
    }

    /** Publikasikan / jadikan draft / arsipkan. */
    public function status(Request $request, Post $landingPost): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Post::STATUSES))]]);
        $this->content->setPostStatus($landingPost, $data['status']);

        return back()->with('success', 'Status berita: '.Post::STATUSES[$data['status']].'.');
    }

    public function destroy(Post $landingPost): RedirectResponse
    {
        $this->content->delete($landingPost);

        return redirect()->route('landing.admin.posts.index')->with('success', 'Berita dihapus.');
    }
}
