<?php namespace Tobuli\Validation;

use Tobuli\Services\AuthManager;

class ClientFormValidator extends Validator {

    /**
     * @var array Validation rules for the test form, they can contain in-built Laravel rules or our custom rules
     */
    public $rules = [
        'create' => [
            'active' => 'boolean',
            'email' => 'nullable|email|unique:users,email|unique_table_msg:user_secondary_credentials,email',
            'phone_number' => 'required|string|max:32|unique:users,phone_number',
            'username' => 'required|string|max:50|unique:users,username',
            'password' => 'required|confirmed',
            'available_maps' => 'required|array',
            'group_id' => 'in:1,2,3,4,5,6,7,8,9',
            'role_id' => 'in:1,2,3,4,5,6,7,8,9',
            'devices_limit' => 'required_if:enable_devices_limit,1|integer',
            'expiration_date' => 'required_if:enable_expiration_date,1|date',
            'default_login_methods' => 'boolean',
            'login_methods' => 'array',
        ],
        'update' => [
            'active' => 'boolean',
            'email' => 'nullable|email|unique:users,email,%s|unique_table_msg:user_secondary_credentials,email',
            'phone_number' => 'required|string|max:32|unique:users,phone_number,%s',
            'username' => 'required|string|max:50|unique:users,username,%s',
            'password' => 'confirmed|required_if:send_account_password_changed_email,1',
            'password_generate' => 'required_with:send_account_password_changed_email',
            'available_maps' => 'required|array',
            'group_id' => 'in:1,2,3,4,5,6,7,8,9',
            'role_id' => 'in:1,2,3,4,5,6,7,8,9',
            // MotoTrack: the device limit is set only when adding a user, so it is not validated on edit
            'expiration_date' => 'required_if:enable_expiration_date,1|date',
            'default_login_methods' => 'boolean',
            'login_methods' => 'array',
        ]
    ];

    public function validate($name, array $data, $id = NULL)
    {
        $methods = AuthManager::getDefaultAuths();

        foreach ($methods as $method => $enabled) {
            $this->rules[$name]['login_methods.'.$method] = 'boolean';
        }

        $this->rules[$name]['available_maps.*'] = 'integer|in:' . implode(',', array_keys(getAvailableMaps()));

        parent::validate($name, $data, $id);
    }
}