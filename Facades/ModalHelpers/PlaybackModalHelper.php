<?php

namespace CustomFacades\ModalHelpers;

use Illuminate\Support\Facades\Facade;

/**
 * @see \ModalHelpers\PlaybackModalHelper
 */
class PlaybackModalHelper extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return 'ModalHelpers\PlaybackModalHelper';
    }
}
