<?php

namespace App\Models\Concerns;

use App\Support\RouteIdCipher;

trait HasEncryptedRouteKey
{
    /**
     * Get the encrypted value of the model's route key.
     */
    public function getRouteKey(): mixed
    {
        $key = $this->getKey();

        if ($key === null) {
            return null;
        }

        return RouteIdCipher::encode(static::class, $key);
    }

    /**
     * Retrieve the model for a bound value.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        $id = RouteIdCipher::decode(static::class, (string) $value);
        if ($id === null) {
            return null;
        }

        return $this->where($this->getRouteKeyName(), $id)->first();
    }
}
