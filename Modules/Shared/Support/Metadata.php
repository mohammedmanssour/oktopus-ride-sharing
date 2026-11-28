<?php

namespace Modules\Shared\Support;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Support\Arr;
use Illuminate\Support\Fluent;
use Modules\Shared\Casts\Metadata as MetadataCast;

class Metadata extends Fluent implements Castable
{
    public function __construct(protected $attributes = [])
    {
        parent::__construct($attributes);
    }

    public static function castUsing(array $arguments): string
    {
        return MetadataCast::class;
    }

    public function except($keys): array
    {
        return Arr::except($this->attributes, $keys);
    }

    public function only($keys): array
    {
        return Arr::only($this->attributes, $keys);
    }

    public function has($keys): bool
    {
        return Arr::has($this->attributes, $keys);
    }
}
