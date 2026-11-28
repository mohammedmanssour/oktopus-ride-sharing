<?php

namespace Modules\Shared\Mixins;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class HttpClientRequestMixin
{
    public function normalized()
    {
        return function () {
            /** @var Request $this */
            if ($this->isJson()) {
                return collect($this->json());
            }

            if ($this->isForm()) {
                return collect($this->parameters());
            }

            return collect($this->data ?? [])->pluck('contents', 'name');
        };
    }

    public function hasData()
    {
        return function ($key, $value = null) {
            /** @var Collection */
            $data = $this->normalized();
            if (! is_array($key)) {
                return $data->get($key) == $value;
            }

            foreach ($key as $k => $v) {
                $res = true && $data->get($k) === $v;
                if (! $res) {
                    return false;
                }
            }

            return true;
        };
    }

    public function hasQueryString()
    {
        return function (string $key, $value) {
            /** @var Request $this */
            $query = $this->toPsrRequest()->getUri()->getQuery();
            $parsed = [];
            parse_str($query, $parsed);

            return Arr::get($parsed, $key) == $value;
        };
    }
}
