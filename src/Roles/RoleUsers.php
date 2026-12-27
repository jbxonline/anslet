<?php

namespace Anslet\Roles;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class RoleUsers
{
    /** @return class-string<Model> */
    public static function model(): string
    {
        $provider = config('auth.guards.'.auth()->getDefaultDriver().'.provider');
        $model = config("auth.providers.$provider.model");

        if (! is_subclass_of($model, Model::class)) {
            throw new LogicException('Anslet role management requires an Eloquent user model on the active guard.');
        }

        return $model;
    }
}
