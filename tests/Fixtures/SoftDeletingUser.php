<?php

namespace Ahinest\LaravelPermissionManager\Tests\Fixtures;

use Illuminate\Database\Eloquent\SoftDeletes;

/** Cuenta anfitriona con borrado lógico y columna personalizada. */
class SoftDeletingUser extends User
{
    use SoftDeletes;

    public const DELETED_AT = 'removed_at';

    protected $table = 'users';
}
