<?php

namespace Ahinest\LaravelPermissionManager\Tests\Fixtures;

class NamedRoleMember extends User
{
    protected $table = 'users';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;
}
