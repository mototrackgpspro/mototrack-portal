<?php namespace Tobuli\Validation;

class PlaybackFormValidator extends Validator {

    /**
     * @var array Validation rules for the playback form
     */
    public $rules = [
        'create' => [
            'device_id'    => 'required|integer',
            'from_date'    => 'required|date',
            'to_date'      => 'required|date',
            'from_time'    => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'to_time'      => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'limit'        => 'sometimes|integer|min:1|max:20000',
            'skip_invalid' => 'sometimes|in:0,1,true,false',
        ]
    ];

}
