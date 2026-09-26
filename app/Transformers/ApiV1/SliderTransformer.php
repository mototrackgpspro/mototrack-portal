<?php

namespace App\Transformers\ApiV1;

use App\Transformers\BaseTransformer;
use Tobuli\Entities\Slider;

class SliderTransformer extends BaseTransformer {

    public function transform($entity)
    {
        if (! $entity) {
            return null;
        }

        return [
            'id'         => (int) $entity->id,
            'title'      => (string) $entity->title,
            'image'      => $entity->hasImage() ? (string)$entity->getImageUrl() : '',
            'link'       => (string) $entity->link,
            'active'     => (int) $entity->active,
            'order'      => (int) $entity->order,
            'created_at' => (string) $entity->created_at,
            'updated_at' => (string) $entity->updated_at,
        ];
    }
}