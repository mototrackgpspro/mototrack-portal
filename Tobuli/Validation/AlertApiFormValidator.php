<?php namespace Tobuli\Validation;

use Illuminate\Validation\Factory as IlluminateValidator;

class AlertApiFormValidator extends Validator {

    /**
     * @var array Validation rules for the alert history API forms
     */
    public $rules = [];

    public function __construct(IlluminateValidator $validator)
    {
        parent::__construct($validator);

        $common = [
            'device_id'    => 'required|integer',
            'from_date'    => 'required|date',
            'to_date'      => 'required|date',
            'from_time'    => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'to_time'      => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'limit'        => 'sometimes|integer|min:1|max:20000',
            'skip_invalid' => 'sometimes|in:0,1,true,false',
        ];

        $this->rules = [
            'overspeed' => array_merge($common, [
                'speed_threshold' => 'sometimes|numeric|min:0',
            ]),
            'harsh_acceleration' => $common,
            'harsh_braking'     => $common,
        ];
    }

}
