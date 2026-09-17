<?php

namespace Tobuli\Entities;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tobuli\Traits\Filterable;
use Tobuli\Traits\Searchable;

class Slider extends AbstractEntity
{
    use Searchable, Filterable;

    protected $table = 'sliders';

    protected $fillable = [
        'title',
        'image',
        'link',
        'active',
        'order',
    ];

    protected $searchable = [
        'title',
        'link',
    ];

    protected $filterables = [
        'active',
    ];

    public function hasImage()
    {
        return $this->image ? true : false;
    }

    public function getImageUrl()
    {
        return asset($this->image);
    }

    public function saveImage(UploadedFile $image)
    {
        if ($this->image)
            $this->deleteImage();

        $extension = strtolower($image->getClientOriginalExtension());
        $name      = Str::random();
        $path      = 'images/sliders/';
        $dir       = public_path($path);

        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $image->move($dir, $name . '.' . $extension);

        $this->image = $path . $name . '.' . $extension;
    }

    public function deleteImage()
    {
        File::delete(public_path($this->image));
    }
}