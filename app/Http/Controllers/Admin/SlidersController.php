<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Slider;

class SlidersController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->input('sorting', ['sort_by' => 'order', 'sort' => 'asc']);

        $items = Slider::search($request->input('search_phrase'))
            ->toPaginator(
                $request->input('limit', 50),
                $sort['sort_by'],
                $sort['sort']
            );

        return $this->api
            ? $items
            : View::make('admin::Sliders.' . ($request->ajax() ? 'table' : 'index'))
                ->with(compact('items'));
    }

    public function create()
    {
        return View::make('admin::Sliders.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'  => 'required|string|max:255',
            'image'  => 'required|image|mimes:jpeg,jpg,png,webp',
            'link'   => 'nullable|string|max:255',
            'active' => 'boolean',
            'order'  => 'nullable|integer',
        ]);

        $slider = new Slider($request->except('image'));
        $slider->active = $request->has('active') ? 1 : 0;
        $slider->saveImage($request->file('image'));
        $slider->save();

        return new JsonResponse(['status' => 1]);
    }

    public function edit(int $id = null)
    {
        $item = Slider::find($id);

        return View::make('admin::Sliders.edit')->with(compact('item'));
    }

    public function update(Request $request, int $id = null)
    {
        $request->validate([
            'title'  => 'required|string|max:255',
            'image'  => 'nullable|image|mimes:jpeg,jpg,png,webp',
            'link'   => 'nullable|string|max:255',
            'active' => 'boolean',
            'order'  => 'nullable|integer',
        ]);

        $item = Slider::find($id ?? $request->get('id'));
        $item->fill($request->except('image'));
        $item->active = $request->has('active') ? 1 : 0;

        if ($image = $request->file('image')) {
            $item->saveImage($image);
        }

        $item->save();

        return new JsonResponse(['status' => 1]);
    }

    public function destroy(Request $request, int $id = null)
    {
        $ids = (array)($id ?: $request->get('id'));

        foreach (Slider::whereIn('id', $ids)->get() as $slider) {
            $slider->deleteImage();
            $slider->delete();
        }

        return new JsonResponse(['status' => 1]);
    }
}