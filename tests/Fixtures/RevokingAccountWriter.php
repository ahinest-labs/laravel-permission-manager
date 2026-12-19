<?php

namespace Ahinest\LaravelPermissionManager\Tests\Fixtures;

use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Simula la revocación de sesiones y un fallo opcional tras eliminar la cuenta. */
class RevokingAccountWriter extends AccountWriter
{
    public function __construct(private bool $fail = false) {}

    public function persist(Model $target, UserOperation $operation, array $attributes): void
    {
        DB::table('test_sessions')->where('user_id', $target->getKey())->delete();
        parent::persist($target, $operation, $attributes);
        if ($this->fail) {
            throw new RuntimeException('writer failure');
        }
    }
}
