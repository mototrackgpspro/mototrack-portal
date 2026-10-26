<?php

namespace App\Transformers\Device;

use App\Transformers\BaseTransformer;
use Tobuli\Entities\Device;

class DeviceIconTransformer extends DeviceTransformer {

    /** box for picture icons that do not turn ("icon" type, e.g. map pins); the picture keeps its shape inside it */
    const MAP_ICON_SIZE = 25;

    /**
     * every turning vehicle ("rotating" type, top view) is drawn exactly this wide on the map; its length follows
     * its own picture (car short, truck long), see the .leaf-device-marker CSS in Frontend/Layouts/loged.blade.php
     */
    const ROTATING_ICON_WIDTH = 15;

    public function transform(Device $entity)
    {
        if (empty($entity->icon_id))
            return $this->defaultIcon($entity->getStatusColor());

        $icon = $entity->icon->toArray();
        $size = ($icon['type'] ?? null) === 'rotating' ? self::ROTATING_ICON_WIDTH : self::MAP_ICON_SIZE;

        return array_merge($icon, ['width' => $size, 'height' => $size, 'color' => null]);
    }

    protected function defaultIcon($color)
    {
        return [
            'id'      => 0,
            'user_id' => null,
            'order'   => 1,
            'type'    => 'arrow',
            'width'   => 15,
            'height'  => 25,
            'path'    => 'assets/images/arrow-ack.png',
            'color'   => $color,

            'by_status' => 0,
        ];
    }
}