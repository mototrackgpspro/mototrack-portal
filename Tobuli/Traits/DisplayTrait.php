<?php

namespace Tobuli\Traits;

trait DisplayTrait
{
    public function getDisplayName(): string
    {
        $displayField = static::$displayField ?? false;

        if (is_string($displayField)) {
            $value = $this->{static::$displayField};

            // Users may have no email now - show the phone number instead
            if (($value === null || $value === '') && $this instanceof \Tobuli\Entities\User) {
                $value = $this->phone_number;
            }

            return (string) $value;
        }

        if (is_array($displayField)) {
            $value = array_map(fn ($field) => (string) $this->$field, $displayField);

            return implode(' ', $value);
        }

        return '';
    }
}
