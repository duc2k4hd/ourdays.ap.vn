<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Bộ kiểm tra dữ liệu tập trung kết hợp allowlist trường chống Mass Assignment.
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * @param array<string, mixed> $input
     * @param array<string, list<string>> $rules
     */
    public static function make(array $input, array $rules): self
    {
        $instance = new self();
        $instance->run($input, $rules);
        return $instance;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Chỉ trả về đúng các trường đã khai báo trong $rules (chống Mass Assignment).
     *
     * @return array<string, mixed>
     */
    public function validated(): array
    {
        return $this->validated;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, list<string>> $rules
     */
    private function run(array $input, array $rules): void
    {
        foreach ($rules as $field => $fieldRules) {
            $present = array_key_exists($field, $input);
            $raw = $present ? $input[$field] : null;
            $value = is_string($raw) ? trim($raw) : $raw;
            $isEmpty = $value === null || $value === '' || $value === [];

            $isRequired = in_array('required', $fieldRules, true);
            if ($isRequired && $isEmpty) {
                $this->addError($field, 'Trường này không được để trống.');
                continue;
            }

            if (!$isRequired && $isEmpty) {
                if ($present) {
                    $this->validated[$field] = null;
                }
                continue;
            }

            foreach ($fieldRules as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                [$ruleName, $param] = array_pad(explode(':', $rule, 2), 2, '');

                match ($ruleName) {
                    'string' => !is_string($value) ? $this->addError($field, 'Giá trị phải là chuỗi ký tự.') : null,
                    'int' => filter_var($value, FILTER_VALIDATE_INT) === false ? $this->addError($field, 'Giá trị phải là số nguyên.') : null,
                    'bool' => !in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true) ? $this->addError($field, 'Giá trị không hợp lệ.') : null,
                    'email' => (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) ? $this->addError($field, 'Địa chỉ email không hợp lệ.') : null,
                    'min' => (is_string($value) && mb_strlen($value, 'UTF-8') < (int) $param) ? $this->addError($field, "Độ dài tối thiểu là {$param} ký tự.") : null,
                    'max' => (is_string($value) && mb_strlen($value, 'UTF-8') > (int) $param) ? $this->addError($field, "Độ dài tối đa là {$param} ký tự.") : null,
                    'in' => !in_array((string) $value, explode(',', $param), true) ? $this->addError($field, 'Giá trị không nằm trong danh sách cho phép.') : null,
                    'timezone' => (!is_string($value) || !in_array($value, timezone_identifiers_list(), true)) ? $this->addError($field, 'Múi giờ không hợp lệ.') : null,
                    default => null,
                };
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $value;
            }
        }
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
