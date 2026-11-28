<?php

namespace Modules\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as Facade;
use Illuminate\Validation\Validator;

abstract class ArrayValidationRules implements ValidationRule, ValidatorAwareRule
{
    protected Validator $validator;

    protected string $message = '';

    public function setValidator(Validator $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    public function withErrorMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $validator = Facade::make($value, $this->rules($value));

        $this->withValidator($validator);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $key => $errors) {
                foreach ($errors as $message) {
                    $this->validator->errors()->add("{$attribute}.{$key}", $message);
                }
            }

            if ($message == $this->message()) {
                $fail($message);
            }

            return;
        }

        $this->validator->after(function () use ($attribute, $validator) {
            $rules = $this->validator->getRules();
            Arr::forget($rules, $attribute);
            foreach ($validator->getRules() as $key => $innerRules) {
                $rules["{$attribute}.{$key}"] = $innerRules;
            }
            $this->validator->setRules($rules);
        });
    }

    abstract public function rules($values = []);

    public function message(): string
    {
        return '';
    }

    protected function withValidator(Validator $validator) {}

    public static function make(...$args): static
    {
        return new static(...$args);
    }
}
