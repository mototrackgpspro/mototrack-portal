<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;
use Tobuli\Entities\BlogPost;

class BlogPostsController extends Controller
{
    private $imagesDirectory = 'images/blog';

    /** action => permission mode of the `blog` permission */
    private $actionModes = [
        'index' => 'view',
        'table' => 'view',
        'create' => 'edit',
        'store' => 'edit',
        'edit' => 'edit',
        'update' => 'edit',
        'tracking' => 'edit',
        'trackingSave' => 'edit',
        'destroy' => 'remove',
    ];

    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            $action = $request->route()->getActionMethod();
            $mode = $this->actionModes[$action] ?? 'edit';

            if (!$request->user() || !$request->user()->perm('blog', $mode)) {
                abort(403, 'Forbidden');
            }

            return $next($request);
        });
    }

    public function tracking()
    {
        $settings = (array)settings('blog_tracking');

        return View::make('Admin.BlogPosts.tracking')->with(compact('settings'));
    }

    public function trackingSave()
    {
        $data = request()->validate([
            'gtm_id' => ['nullable', 'regex:/^GTM-[A-Z0-9]{4,12}$/'],
            'ga_id' => ['nullable', 'regex:/^(G|UA|AW)-[A-Z0-9-]{4,20}$/'],
            'fb_pixel_id' => ['nullable', 'regex:/^[0-9]{5,20}$/'],
            'tiktok_pixel_id' => ['nullable', 'regex:/^[A-Z0-9]{8,32}$/'],
        ], [
            'gtm_id.regex' => 'Google Tag Manager ID must look like GTM-XXXXXXX.',
            'ga_id.regex' => 'Google Analytics ID must look like G-XXXXXXXXXX.',
            'fb_pixel_id.regex' => 'Facebook Pixel ID must be numeric.',
            'tiktok_pixel_id.regex' => 'TikTok Pixel ID must be uppercase letters/digits.',
        ]);

        settings()->set('blog_tracking', array_map(function ($v) {
            return trim((string)$v);
        }, $data));

        return ['status' => 1];
    }

    public function index()
    {
        return $this->getList('index');
    }

    public function table()
    {
        return $this->getList('table');
    }

    private function getList(string $view)
    {
        $items = BlogPost::search(request('search_phrase'))->toPaginator(
            request('limit', 25),
            request('sorting.sort_by', 'id'),
            request('sorting.sort', 'DESC')
        );

        return View::make('Admin.BlogPosts.' . $view)->with(compact('items'));
    }

    public function create()
    {
        $item = new BlogPost(['status' => BlogPost::STATUS_DRAFT]);

        return View::make('Admin.BlogPosts.create')->with(compact('item'));
    }

    public function edit(int $id)
    {
        return View::make('Admin.BlogPosts.edit')->with('item', BlogPost::findOrFail($id));
    }

    public function store()
    {
        $data = $this->validateForm();

        $data['slug'] = BlogPost::uniqueSlug($data['slug'] ?: $data['title']);
        $data['author_id'] = auth()->id();
        $data = $this->handleImage($data);
        $data = $this->handlePublishedAt($data);

        BlogPost::create($data);

        return ['status' => 1];
    }

    public function update(int $id)
    {
        $post = BlogPost::findOrFail($id);

        $data = $this->validateForm();

        $data['slug'] = BlogPost::uniqueSlug($data['slug'] ?: $data['title'], $post->id);
        $data = $this->handleImage($data, $post);
        $data = $this->handlePublishedAt($data, $post);

        $post->update($data);

        return ['status' => 1];
    }

    public function destroy()
    {
        $posts = BlogPost::whereIn('id', (array)request('id'))->get();

        foreach ($posts as $post) {
            $this->deleteImage($post);
            $post->delete();
        }

        return ['status' => 1];
    }

    private function validateForm(): array
    {
        $data = request()->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'alpha_dash', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['required', 'string'],
            'status' => ['required', Rule::in([BlogPost::STATUS_DRAFT, BlogPost::STATUS_PUBLISHED])],
            'published_at' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'max:4096'],
            'remove_image' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['nullable', 'boolean'],
        ]);

        $data['noindex'] = !empty($data['noindex']);

        return $data;
    }

    private function handleImage(array $data, ?BlogPost $post = null): array
    {
        $file = request()->file('image');

        if ($file) {
            $name = 'blog_' . time() . '_' . substr(md5(uniqid('', true)), 0, 8) . '.' . $file->guessExtension();
            $file->move(public_path($this->imagesDirectory), $name);

            $this->deleteImage($post);
            $data['featured_image'] = $this->imagesDirectory . '/' . $name;
        } elseif (!empty($data['remove_image'])) {
            $this->deleteImage($post);
            $data['featured_image'] = null;
        }

        unset($data['image'], $data['remove_image']);

        return $data;
    }

    private function deleteImage(?BlogPost $post = null): void
    {
        if (!$post || !$post->featured_image) {
            return;
        }

        // Only remove files this controller uploaded.
        if (strpos($post->featured_image, $this->imagesDirectory . '/') !== 0) {
            return;
        }

        $path = public_path($post->featured_image);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function handlePublishedAt(array $data, ?BlogPost $post = null): array
    {
        if (!empty($data['published_at'])) {
            $data['published_at'] = Carbon::parse($data['published_at']);
        } elseif ($data['status'] === BlogPost::STATUS_PUBLISHED) {
            // Keep the original date when re-saving; default to now on first publication.
            $data['published_at'] = ($post ? $post->published_at : null) ?: Carbon::now();
        } else {
            $data['published_at'] = null;
        }

        return $data;
    }
}
