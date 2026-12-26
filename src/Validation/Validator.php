<?php

declare(strict_types=1);

namespace App\Validation;

/**
 * 极简链式校验器。
 *
 * 用法：
 *   $v = Validator::make($data)
 *       ->field('name', '用户名')->required()->max(32)
 *       ->field('password', '密码')->required()->min(6)->max(32);
 *   if (!$v->validate()) { return Responder::fail(400, $v->firstError()); }
 *
 * 注意：required/min/max 不做 trim，密码等字段保持原样；字符串长度按 mb_strlen 计算。
 */
final class Validator
{
    /** @var array<string, array<int, array{0: string, 1: array}>> field => rules */
    private array $rules = [];

    /** @var array<string, string> field => label */
    private array $labels = [];

    private array $errors = [];

    private string $currentField = '';

    private function __construct(private readonly array $data)
    {
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    /**
     * 开始校验一个字段，$label 用于错误文案
     */
    public function field(string $name, string $label = ''): self
    {
        $this->currentField = $name;
        $this->labels[$name] = $label !== '' ? $label : $name;

        return $this;
    }

    public function required(): self
    {
        return $this->add('required');
    }

    public function min(int $length): self
    {
        return $this->add('min', [$length]);
    }

    public function max(int $length): self
    {
        return $this->add('max', [$length]);
    }

    public function email(): self
    {
        return $this->add('email');
    }

    /**
     * 必须是整数字符串或整数（"1" 合法，"1a" 不合法）
     */
    public function int(): self
    {
        return $this->add('int');
    }

    public function between(int $min, int $max): self
    {
        return $this->add('between', [$min, $max]);
    }

    /**
     * 值必须在候选集内（严格比较；整数字符串会先转 int 再比对）
     *
     * @param array<int, int|string> $allowed
     */
    public function in(array $allowed): self
    {
        return $this->add('in', [$allowed]);
    }

    public function validate(): bool
    {
        $this->errors = [];
        foreach ($this->rules as $field => $rules) {
            $value = $this->data[$field] ?? null;
            foreach ($rules as [$rule, $args]) {
                $error = $this->check($field, $value, $rule, $args);
                if ($error !== null) {
                    $this->errors[$field][] = $error;
                    break; // 同一字段只报第一个错误
                }
            }
        }

        return $this->errors === [];
    }

    public function firstError(): string
    {
        foreach ($this->errors as $errors) {
            return $errors[0];
        }

        return '';
    }

    public function value(string $field, mixed $default = null): mixed
    {
        return $this->data[$field] ?? $default;
    }

    public function str(string $field, string $default = ''): string
    {
        $value = $this->data[$field] ?? $default;

        return is_string($value) ? $value : (string) $value;
    }

    public function intValue(string $field, int $default = 0): int
    {
        $value = $this->data[$field] ?? $default;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return $default;
    }

    private function add(string $rule, array $args = []): self
    {
        if ($this->currentField === '') {
            throw new \LogicException('先调用 field() 再添加规则');
        }
        $this->rules[$this->currentField][] = [$rule, $args];

        return $this;
    }

    private function check(string $field, mixed $value, string $rule, array $args): ?string
    {
        $label = $this->labels[$field];

        switch ($rule) {
            case 'required':
                if ($value === null || $value === '' || (is_array($value) && $value === [])) {
                    return $label . '不能为空';
                }
                return null;
            case 'min':
                if ($value !== null && $value !== '' && mb_strlen((string) $value) < $args[0]) {
                    return $label . '长度不能少于 ' . $args[0] . ' 个字符';
                }
                return null;
            case 'max':
                if ($value !== null && mb_strlen((string) $value) > $args[0]) {
                    return $label . '长度不能超过 ' . $args[0] . ' 个字符';
                }
                return null;
            case 'email':
                if ($value !== null && $value !== '' && filter_var((string) $value, FILTER_VALIDATE_EMAIL) === false) {
                    return $label . '格式不正确';
                }
                return null;
            case 'int':
                if ($value !== null && $value !== '' && !is_int($value)
                    && !(is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
                    return $label . '必须是整数';
                }
                return null;
            case 'between':
                if ((is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1))) {
                    $num = (int) $value;
                    if ($num < $args[0] || $num > $args[1]) {
                        return $label . '必须在 ' . $args[0] . ' 到 ' . $args[1] . ' 之间';
                    }
                }
                return null;
            case 'in':
                if ($value !== null && $value !== '' && !in_array($value, $args[0], true)) {
                    // JSON 里数字可能被发成整数字符串（"6"），转 int 后再比对一次
                    $normalized = is_string($value) && preg_match('/^-?\d+$/', $value) === 1
                        ? (int) $value
                        : $value;
                    if (!in_array($normalized, $args[0], true)) {
                        return $label . '的值不合法';
                    }
                }
                return null;
        }

        throw new \LogicException('未知校验规则: ' . $rule);
    }
}
