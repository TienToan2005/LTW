<?php

/**
 * Kiểm tra dữ liệu đầu vào. Gom lỗi theo từng trường rồi trả về một lần
 * (HTTP 422) để giao diện tô đỏ đúng ô nhập.
 *
 *   $v = new Validator(input_all());
 *   $name = $v->str('supplier_name', 'Tên nhà cung cấp', ['required' => true, 'max' => 150]);
 *   $v->assert();   // ném ApiException 422 nếu có lỗi
 */
final class Validator
{
    /** @var array<string,string> */
    public array $errors = [];
    private array $in;

    public function __construct(array $input)
    {
        $this->in = $input;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->in);
    }

    public function raw(string $key)
    {
        return $this->in[$key] ?? null;
    }

    public function fail(string $key, string $message): void
    {
        if (!isset($this->errors[$key])) {
            $this->errors[$key] = $message;
        }
    }

    private function text(string $key): string
    {
        $v = $this->in[$key] ?? '';
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        return is_scalar($v) ? trim((string) $v) : '';
    }

    /** Chuỗi. Options: required, min, max, pattern, pattern_msg. Rỗng và không bắt buộc thì trả về null. */
    public function str(string $key, string $label, array $o = []): ?string
    {
        $v = $this->text($key);
        if ($v === '') {
            if (!empty($o['required'])) {
                $this->fail($key, "$label không được để trống.");
            }
            return null;
        }
        $len = mb_strlen($v);
        if (isset($o['min']) && $len < $o['min']) {
            $this->fail($key, "$label phải có ít nhất {$o['min']} ký tự.");
        }
        if (isset($o['max']) && $len > $o['max']) {
            $this->fail($key, "$label không được dài quá {$o['max']} ký tự.");
        }
        if (isset($o['pattern']) && !preg_match($o['pattern'], $v)) {
            $this->fail($key, $o['pattern_msg'] ?? "$label không đúng định dạng.");
        }
        return $v;
    }

    public function email(string $key, string $label, array $o = []): ?string
    {
        $v = $this->str($key, $label, $o + ['max' => 100]);
        if ($v !== null && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->fail($key, "$label không đúng định dạng email.");
        }
        return $v;
    }

    /** Số nguyên. Options: required, min, max. */
    public function int(string $key, string $label, array $o = []): ?int
    {
        $v = $this->text($key);
        if ($v === '') {
            if (!empty($o['required'])) {
                $this->fail($key, "$label không được để trống.");
            }
            return null;
        }
        if (!preg_match('/^-?\d+$/', $v)) {
            $this->fail($key, "$label phải là số nguyên.");
            return null;
        }
        $n = (int) $v;
        if (isset($o['min']) && $n < $o['min']) {
            $this->fail($key, "$label phải từ {$o['min']} trở lên.");
        }
        if (isset($o['max']) && $n > $o['max']) {
            $this->fail($key, "$label không được lớn hơn {$o['max']}.");
        }
        return $n;
    }

    /** Số tiền (tối đa 2 chữ số thập phân, 13 chữ số phần nguyên). Options: required, min, max, min_exclusive. */
    public function money(string $key, string $label, array $o = []): ?float
    {
        $v = $this->text($key);
        if ($v === '') {
            if (!empty($o['required'])) {
                $this->fail($key, "$label không được để trống.");
            }
            return null;
        }
        if (!preg_match('/^-?\d{1,13}(\.\d{1,2})?$/', $v)) {
            $this->fail($key, "$label phải là số tiền hợp lệ (tối đa 2 chữ số thập phân).");
            return null;
        }
        $n = round((float) $v, 2);
        if (isset($o['min']) && $n < $o['min']) {
            $this->fail($key, "$label không được nhỏ hơn " . number_format((float) $o['min'], 0, ',', '.') . '.');
        }
        if (isset($o['min_exclusive']) && $n <= $o['min_exclusive']) {
            $this->fail($key, "$label phải lớn hơn " . number_format((float) $o['min_exclusive'], 0, ',', '.') . '.');
        }
        if (isset($o['max']) && $n > $o['max']) {
            $this->fail($key, "$label không được lớn hơn " . number_format((float) $o['max'], 0, ',', '.') . '.');
        }
        return $n;
    }

    /** Ngày dạng Y-m-d, kiểm tra ngày có thật. Options: required, max_today (không cho ngày tương lai). */
    public function date(string $key, string $label, array $o = []): ?string
    {
        $v = $this->text($key);
        if ($v === '') {
            if (!empty($o['required'])) {
                $this->fail($key, "$label không được để trống.");
            }
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            $this->fail($key, "$label không phải ngày hợp lệ.");
            return null;
        }
        if (!empty($o['max_today']) && $v > today()) {
            $this->fail($key, "$label không được là ngày trong tương lai.");
        }
        return $v;
    }

    /** Giá trị phải thuộc danh sách cho phép. */
    public function enum(string $key, string $label, array $allowed, array $o = []): ?string
    {
        $v = $this->text($key);
        if ($v === '') {
            if (!empty($o['required'])) {
                $this->fail($key, "$label không được để trống.");
            }
            return $o['default'] ?? null;
        }
        if (!in_array($v, $allowed, true)) {
            $this->fail($key, "$label không hợp lệ.");
            return null;
        }
        return $v;
    }

    /** Cờ 0/1. */
    public function bool(string $key, bool $default = false): bool
    {
        if (!$this->has($key)) {
            return $default;
        }
        $v = $this->in[$key];
        if (is_string($v)) {
            return in_array(strtolower(trim($v)), ['1', 'true', 'on', 'yes'], true);
        }
        return (bool) $v;
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** Ném ApiException 422 nếu có lỗi. */
    public function assert(): void
    {
        if ($this->errors !== []) {
            throw new ApiException('Dữ liệu chưa hợp lệ. Hãy kiểm tra các ô được tô đỏ.', 422, $this->errors);
        }
    }
}
