<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\SliderTransformer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Slider;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class SlidersController extends Controller
{
    use CachesApiJson;

    public function index()
    {
        return $this->cachedJson('sliders', function () {
            return $this->buildIndex();
        });
    }

    protected function buildIndex()
    {
        $items = Slider::where('active', 1)
            ->orderBy('order')
            ->get();

        return response()->json([
            'items' => FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
                ->collection($items, SliderTransformer::class)
                ->toArray(),
            'status' => 1
        ], 200);
    }

    public function show($id)
    {
        $item = Slider::find($id);

        if (!$item)
            return response()->json(['status' => 0, 'message' => trans('front.slider_not_found')], 404);

        return response()->json([
            'item' => FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
                ->item($item, SliderTransformer::class)
                ->toArray(),
            'status' => 1
        ], 200);
    }

    public function store()
    {
        if ($response = $this->checkAdmin())
            return $response;

        $image = request()->file('image');

        $this->validateData($this->data, $image, true);

        $slider = new Slider(array_except($this->data, 'image'));
        $slider->active = array_key_exists('active', $this->data) && filter_var($this->data['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        if ($image)
            $slider->saveImage($image);

        $slider->save();

        return response()->json([
            'status' => 1,
            'item' => FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
                ->item($slider, SliderTransformer::class)
                ->toArray()
        ], 200);
    }

    public function update($id)
    {
        if ($response = $this->checkAdmin())
            return $response;

        $image = request()->file('image');

        $this->validateData($this->data, $image);

        $item = Slider::find($id);

        if (!$item)
            return response()->json(['status' => 0, 'message' => trans('front.slider_not_found')], 404);

        $item->fill(array_except($this->data, 'image'));
        $item->active = array_key_exists('active', $this->data) && filter_var($this->data['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        if ($image)
            $item->saveImage($image);

        $item->save();

        return response()->json(['status' => 1], 200);
    }

    public function destroy($id)
    {
        if ($response = $this->checkAdmin())
            return $response;

        $item = Slider::find($id);

        if (!$item)
            return response()->json(['status' => 0, 'message' => trans('front.slider_not_found')], 404);

        $item->deleteImage();
        $item->delete();

        return response()->json(['status' => 1], 200);
    }

    private function validateData(array $data, UploadedFile $image = null, bool $imageRequired = false)
    {
        $validator = Validator::make($data, [
            'title'  => 'required|string|max:255',
            'link'   => 'nullable|string|max:255',
            'active' => 'boolean',
            'order'  => 'nullable|integer',
        ]);

        if ($imageRequired && !$image) {
            $validator->errors()->add('image', 'The image field is required.');
        }

        if ($image && !in_array(strtolower($image->getClientOriginalExtension()), ['jpeg', 'jpg', 'png', 'webp'])) {
            $validator->errors()->add('image', 'The image must be a file of type: jpeg, jpg, png, webp.');
        }

        if ($validator->errors()->count()) {
            throw new ValidationException($validator->errors());
        }
    }

    private function checkAdmin()
    {
        if (!$this->user->isAdmin())
            return response()->json(['status' => 0], 403);
    }
}