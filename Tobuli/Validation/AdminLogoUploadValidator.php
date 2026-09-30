<?php namespace Tobuli\Validation;

class AdminLogoUploadValidator extends Validator {

    /**
     * @var array Validation rules for the test form, they can contain in-built Laravel rules or our custom rules
     */
    public $rules = [
        'update' => [
            // high-quality logos allowed: any pixel size, up to 20 MB (no height/width limit)
            'login_page_logo' => 'image|mimes:jpeg,jpg,png,gif,svg,webp|max:20480',
            'frontpage_logo'  => 'image|mimes:jpeg,jpg,png,gif,svg,webp|max:20480',
            'favicon'         => 'image|mimes:ico,png,jpg,jpeg,gif,svg,webp|max:20480|dimensions:min_width=16,min_height=16,max_width=2048,max_height=2048',
            'background'      => 'image|mimes:jpeg,jpg,png,gif,webp|max:20480|dimensions:min_width=1024,max_width=8000,max_height=8000',

            'welcome_text' => 'max:255',
            'bottom_text' => 'max:2000',
            'apple_store_link' => 'url',
            'google_play_link' => 'url',
        ]
    ];

}
