<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Tutorial;

/**
 * Admin > Tutorials: the videos the mobile app lists under Account > Tutorials. Admin only.
 */
class TutorialsController extends Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            if (! auth()->user() || ! auth()->user()->isAdmin()) {
                abort(403);
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $sort = $request->input('sorting', ['sort_by' => 'order', 'sort' => 'asc']);

        $items = Tutorial::search($request->input('search_phrase'))
            ->toPaginator(
                $request->input('limit', 50),
                $sort['sort_by'],
                $sort['sort']
            );

        return $this->api
            ? $items
            : View::make('admin::Tutorials.' . ($request->ajax() ? 'table' : 'index'))
                ->with(compact('items'));
    }

    public function create()
    {
        return View::make('admin::Tutorials.create');
    }

    public function store(Request $request)
    {
        $request->validate($this->rules());

        $tutorial = new Tutorial($request->only(['title', 'description', 'youtube_url', 'order']));
        $tutorial->active = $request->has('active') ? 1 : 0;
        $tutorial->save();

        return new JsonResponse(['status' => 1]);
    }

    public function edit(int $id = null)
    {
        $item = Tutorial::findOrFail($id);

        return View::make('admin::Tutorials.edit')->with(compact('item'));
    }

    public function update(Request $request, int $id = null)
    {
        $request->validate($this->rules());

        $item = Tutorial::findOrFail($id ?? $request->get('id'));
        $item->fill($request->only(['title', 'description', 'youtube_url', 'order']));
        $item->active = $request->has('active') ? 1 : 0;
        $item->save();

        return new JsonResponse(['status' => 1]);
    }

    public function destroy(Request $request, int $id = null)
    {
        $ids = (array) ($id ?: $request->get('id'));

        Tutorial::whereIn('id', $ids)->delete();

        return new JsonResponse(['status' => 1]);
    }

    private function rules()
    {
        return [
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'youtube_url' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (! Tutorial::youtubeId($value)) {
                    $fail('Enter a YouTube video link, for example https://youtu.be/xxxxxxxxxxx');
                }
            }],
            'active'      => 'boolean',
            'order'       => 'nullable|integer|min:0|max:65535',
        ];
    }
}
