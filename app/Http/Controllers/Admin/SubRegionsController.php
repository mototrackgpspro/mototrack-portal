<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\SubRegion;

class SubRegionsController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->input('sorting', ['sort_by' => 'title', 'sort' => 'asc']);

        $items = SubRegion::with('region')
            ->search($request->input('search_phrase'))
            ->filter($request->all())
            ->toPaginator(
                $request->input('limit', 50),
                $sort['sort_by'],
                $sort['sort']
            );

        return $this->api
            ? $items
            : View::make('admin::SubRegions.' . ($request->ajax() ? 'table' : 'index'))
                ->with(compact('items'));
    }

    public function create()
    {
        $regions = \Tobuli\Entities\Region::orderBy('title')
            ->pluck('title', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        return View::make('admin::SubRegions.create')->with(compact('regions'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'  => 'required|string|max:255',
            'region_id' => 'required|exists:regions,id',
        ]);

        $subRegion = new SubRegion($request->all());
        $subRegion->save();

        return new JsonResponse(['status' => 1]);
    }

    public function edit(int $id = null)
    {
        $item = SubRegion::with('region')->find($id);
        $regions = \Tobuli\Entities\Region::orderBy('title')
            ->pluck('title', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        return View::make('admin::SubRegions.edit')->with(compact('item', 'regions'));
    }

    public function update(Request $request, int $id = null)
    {
        $request->validate([
            'title'  => 'required|string|max:255',
            'region_id' => 'required|exists:regions,id',
        ]);

        $item = SubRegion::find($id ?? $request->get('id'));
        $item->fill($request->all());

        $item->save();

        return new JsonResponse(['status' => 1]);
    }

    public function destroy(Request $request, int $id = null)
    {
        $ids = (array)($id ?: $request->get('id'));

        SubRegion::whereIn('id', $ids)->delete();

        return new JsonResponse(['status' => 1]);
    }
}
