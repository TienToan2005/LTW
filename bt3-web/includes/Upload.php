<?php

/**
 * Tải file lên: logo (công khai, nằm trong public/uploads/logos) và
 * file hóa đơn (riêng tư, nằm trong storage/invoices, chỉ tải qua api/invoice.php sau khi đăng nhập).
 *
 * Kiểm tra: kích thước, loại file thật (đọc nội dung, không tin tên file / Content-Type do trình duyệt gửi),
 * tên lưu ngẫu nhiên. Không nhận SVG vì SVG có thể chứa script.
 */
final class Upload
{
    private static function kinds(): array
    {
        return [
            'logo' => [
                'dir'   => PUBLIC_PATH . '/uploads/logos',
                'rel'   => 'uploads/logos/',
                'mimes' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
                'max'   => (int) config('upload.logo_max_bytes'),
                'label' => 'Logo',
                'hint'  => 'JPG, PNG hoặc WebP',
            ],
            'invoice' => [
                'dir'   => STORAGE_PATH . '/invoices',
                'rel'   => 'invoices/',
                'mimes' => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'],
                'max'   => (int) config('upload.invoice_max_bytes'),
                'label' => 'File hóa đơn',
                'hint'  => 'PDF, JPG hoặc PNG',
            ],
        ];
    }

    /** Có người dùng chọn file ở trường này không. */
    public static function incoming(string $field): ?array
    {
        $f = $_FILES[$field] ?? null;
        if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
            return null;
        }
        return (int) $f['error'] === UPLOAD_ERR_NO_FILE ? null : $f;
    }

    /**
     * Kiểm tra và lưu file. Trả về đường dẫn tương đối để lưu vào CSDL.
     * Ném ApiException 422 (gắn vào $field) nếu file không hợp lệ.
     */
    public static function store(array $file, string $kind, string $field): string
    {
        $k = self::kinds()[$kind];
        $label = $k['label'];

        switch ((int) $file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                self::reject($field, "$label vượt quá dung lượng máy chủ cho phép (tối đa " . human_bytes($k['max']) . ').');
                break;
            default:
                self::reject($field, "Không tải được $label lên. Hãy thử lại.");
        }

        $tmp = (string) $file['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            self::reject($field, "Không tải được $label lên. Hãy thử lại.");
        }
        if ((int) $file['size'] > $k['max']) {
            self::reject($field, "$label không được lớn hơn " . human_bytes($k['max']) . '.');
        }

        $mime = self::detectMime($tmp);
        if (!isset($k['mimes'][$mime])) {
            self::reject($field, "$label chỉ nhận định dạng {$k['hint']}.");
        }
        if ($kind === 'logo' && @getimagesize($tmp) === false) {
            self::reject($field, "$label không phải ảnh hợp lệ.");
        }

        if (!is_dir($k['dir']) && !mkdir($k['dir'], 0775, true) && !is_dir($k['dir'])) {
            throw new RuntimeException('Không tạo được thư mục lưu file: ' . $k['dir']);
        }
        $name = bin2hex(random_bytes(16)) . '.' . $k['mimes'][$mime];
        if (!move_uploaded_file($tmp, $k['dir'] . '/' . $name)) {
            throw new RuntimeException('Không lưu được file tải lên.');
        }
        return $k['rel'] . $name;
    }

    /** Xóa file đã lưu (bỏ qua nếu không có). Chỉ xóa trong đúng thư mục của loại file. */
    public static function remove(?string $relative, string $kind): void
    {
        $path = self::absolute($relative, $kind);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    /** Đường dẫn tuyệt đối của file đã lưu, hoặc null nếu đường dẫn không hợp lệ. */
    public static function absolute(?string $relative, string $kind): ?string
    {
        if ($relative === null || $relative === '') {
            return null;
        }
        $k = self::kinds()[$kind];
        if (strpos($relative, $k['rel']) !== 0) {
            return null;
        }
        $base = basename($relative);
        if ($base === '' || $base === '.' || $base === '..' || $base !== substr($relative, strlen($k['rel']))) {
            return null;
        }
        return $k['dir'] . '/' . $base;
    }

    /** Loại MIME thật của file. */
    public static function detectMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $f = finfo_open(FILEINFO_MIME_TYPE);
            if ($f !== false) {
                $mime = finfo_file($f, $path);
                finfo_close($f);
                if (is_string($mime)) {
                    return $mime;
                }
            }
        }
        return function_exists('mime_content_type') ? (string) mime_content_type($path) : '';
    }

    private static function reject(string $field, string $message): void
    {
        throw new ApiException($message, 422, [$field => $message]);
    }
}
