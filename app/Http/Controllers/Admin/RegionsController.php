<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Region;

class RegionsController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->input('sorting', ['sort_by' => 'title', 'sort' => 'asc']);

        $items = Region::search($request->input('search_phrase'))
            ->toPaginator(
                $request->input('limit', 50),
                $sort['sort_by'],
                $sort['sort']
            );

        return $this->api
            ? $items
            : View::make('admin::Regions.' . ($request->ajax() ? 'table' : 'index'))
                ->with(compact('items'));
    }

    public function create()
    {
        return View::make('admin::Regions.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $region = new Region($request->all());
        $region->save();

        return new JsonResponse(['status' => 1]);
    }

    public function edit(int $id = null)
    {
        $item = Region::find($id);

        return View::make('admin::Regions.edit')->with(compact('item'));
    }

    public function update(Request $request, int $id = null)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $item = Region::find($id ?? $request->get('id'));
        $item->fill($request->all());

        $item->save();

        return new JsonResponse(['status' => 1]);
    }

    public function destroy(Request $request, int $id = null)
    {
        $ids = (array)($id ?: $request->get('id'));

        Region::whereIn('id', $ids)->delete();

        return new JsonResponse(['status' => 1]);
    }
}
