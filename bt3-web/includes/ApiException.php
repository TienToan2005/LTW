<?php

/**
 * Lỗi có thể trả thẳng cho người dùng dưới dạng JSON.
 * $status    : mã HTTP (400, 401, 403, 404, 409, 422...)
 * $errors    : lỗi theo từng trường, ví dụ ['tax_code' => 'Mã số thuế đã tồn tại.']
 * $codeName  : mã ngắn để JavaScript nhận biết (unauthenticated, forbidden, csrf...)
 */
class ApiException extends RuntimeException
{
    public int $status;
    public array $errors;
    public string $codeName;

    public function __construct(string $message, int $status = 400, array $errors = [], string $codeName = '')
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
        $this->codeName = $codeName;
    }
}
