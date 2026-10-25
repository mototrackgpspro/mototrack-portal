<?php

namespace App\Transformers\Device;

use App\Transformers\BaseTransformer;
use Tobuli\Entities\Device;

class DeviceIconTransformer extends DeviceTransformer {

    const MAP_ICON_SIZE = 30;

    public function transform(Device $entity)
    {
        if (empty($entity->icon_id))
            return $this->defaultIcon($entity->getStatusColor());

        // every picture icon is shown on the map in the same small box (the picture keeps its shape inside it)
        return array_merge(
            $entity->icon->toArray(),
            [
                'width'  => self::MAP_ICON_SIZE,
                'height' => self::MAP_ICON_SIZE,
                'color'  => null,
            ]
        );
    }

    protected function defaultIcon($color)
    {
        return [
            'id'      => 0,
            'user_id' => null,
            'order'   => 1,
            'type'    => 'arrow',
            'width'   => 25,
            'height'  => 33,
            'path'    => 'assets/images/arrow-ack.png',
            'color'   => $color,

            'by_status' => 0,
        ];
    }
}