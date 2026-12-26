<?php

class Media
{
    public static function bytes(string $value): int
    {
        $value = trim($value);
        $n = (int)$value;
        switch (strtolower(substr($value, -1))) {
            case 'g': return $n * 1024 * 1024 * 1024;
            case 'm': return $n * 1024 * 1024;
            case 'k': return $n * 1024;
            default: return $n;
        }
    }

    public static function size(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1, ',', '.'), '0'), ',') . ' MB';
        return number_format(max(0, $bytes) / 1024, 0, ',', '.') . ' KB';
    }

    public static function limits(): array
    {
        $file = self::bytes((string)ini_get('upload_max_filesize'));
        $post = self::bytes((string)ini_get('post_max_size'));
        if ($file <= 0) $file = $post;
        if ($post > 0 && $file > $post) $file = $post;
        return ['file' => $file, 'post' => $post];
    }

    public static function limitText(): string
    {
        $l = self::limits();
        return 'Limite: ' . self::size($l['file']) . ' por imagem e ' . self::size($l['post']) . ' no total do formulário.';
    }

    public static function validName(string $name): bool
    {
        return $name !== '' && $name === basename($name) && $name[0] !== '.'
            && preg_match('/\.(jpe?g|png|gif|webp|avif)$/i', $name) === 1;
    }

    public static function files(): array
    {
        $result = [];
        if (!is_dir(UPLOADS_PATH)) return $result;
        foreach (scandir(UPLOADS_PATH) as $name) {
            $path = UPLOADS_PATH . '/' . $name;
            if (!self::validName($name) || !is_file($path) || is_link($path)) continue;
            $result[] = [
                'name' => $name,
                'url' => uploads(rawurlencode($name)),
                'thumb' => self::thumb($name),
                'size' => filesize($path),
                'time' => filemtime($path),
            ];
        }
        usort($result, fn($a, $b) => [$b['time'], $a['name']] <=> [$a['time'], $b['name']]);
        return $result;
    }

    public static function thumb(string $image): string
    {
        if (self::isExternal($image)) return $image;
        $name = ltrim($image, '/');
        if (self::validName($name) && is_file(UPLOADS_PATH . '/thumbs/' . $name . '.webp')) {
            return uploads('thumbs/' . rawurlencode($name . '.webp'));
        }
        return uploads($image === '' ? '' : rawurlencode($name));
    }

    private static function isExternal(string $image): bool
    {
        return filter_var($image, FILTER_VALIDATE_URL) !== false;
    }

    /** Atributos opcionais para usar a miniatura quando ela existir. */
    public static function srcset(string $image): string
    {
        $image = ltrim($image, '/');
        if ($image === '' || !self::validName($image)) return '';
        $path = UPLOADS_PATH . '/' . $image;
        $thumb = UPLOADS_PATH . '/thumbs/' . $image . '.webp';
        if (!is_file($path) || !is_file($thumb)) return '';
        $full = @getimagesize($path);
        $small = @getimagesize($thumb);
        if (!$full || !$small) return '';
        $attrs = ' width="' . (int)$full[0] . '" height="' . (int)$full[1] . '"';
        if ($small[0] < $full[0]) {
            $attrs .= ' srcset="' . htmlspecialchars(self::thumb($image), ENT_QUOTES, 'UTF-8') . ' ' . (int)$small[0] . 'w, '
                . htmlspecialchars(uploads(rawurlencode($image)), ENT_QUOTES, 'UTF-8') . ' ' . (int)$full[0] . 'w"'
                . ' sizes="(max-width: 768px) 100vw, 50vw"';
        }
        return $attrs;
    }

    /** Converte imagens estáticas para WebP e cria uma miniatura. GIFs preservam a animação. */
    public static function optimize(string $filename): string
    {
        $path = UPLOADS_PATH . '/' . $filename;
        if (!extension_loaded('gd') || !function_exists('imagewebp')) return $filename;
        $info = @getimagesize($path);
        if (!$info) return $filename;
        [$w, $h, $type] = $info;
        // Evita consumir memória demais com imagens de dimensões enormes.
        if ($w * $h > 40000000) return $filename;

        try {
            $im = @imagecreatefromstring((string)file_get_contents($path));
            if (!$im) return $filename;
            if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($path);
                $orientation = (int)($exif['Orientation'] ?? 1);
                $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
                if ($angle) {
                    $rotated = imagerotate($im, $angle, 0);
                    if ($rotated) $im = $rotated;
                }
            }

            $animatedOrGif = $type === IMAGETYPE_GIF;
            if (!$animatedOrGif) {
                $main = self::resize($im, 1920);
                $newName = preg_replace('/\.[^.]+$/', '', $filename) . '.webp';
                $newPath = UPLOADS_PATH . '/' . $newName;
                $tmp = $newPath . '.tmp';
                if (@imagewebp($main, $tmp, 82)) {
                    // Mantém o original se a conversão aumentar um arquivo já pequeno.
                    $keepOriginal = filesize($tmp) >= filesize($path)
                        && max(imagesx($im), imagesy($im)) <= 1920;
                    if (!$keepOriginal && rename($tmp, $newPath)) {
                        if ($newPath !== $path) @unlink($path);
                        $filename = $newName;
                    } else {
                        @unlink($tmp);
                    }
                } else {
                    @unlink($tmp);
                }
            }

            $dir = UPLOADS_PATH . '/thumbs';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            @imagewebp(self::resize($im, 640), $dir . '/' . $filename . '.webp', 80);
        } catch (Throwable $e) {
            error_log('Media optimize: ' . $e->getMessage());
        }
        return $filename;
    }

    private static function resize($im, int $max)
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $out;
    }

    public static function remove(string $filename): void
    {
        $name = basename($filename);
        if (is_file(UPLOADS_PATH . '/' . $name)) @unlink(UPLOADS_PATH . '/' . $name);
        if (is_file(UPLOADS_PATH . '/thumbs/' . $name . '.webp')) @unlink(UPLOADS_PATH . '/thumbs/' . $name . '.webp');
    }

    /** Verifica todos os lugares que podem reutilizar uma imagem. */
    public static function inUse(PDO $pdo, string $image): bool
    {
        $name = basename($image);
        $matches = function ($value) use ($name): bool {
            if (!is_string($value) || $value === '') return false;
            if ($value === $name || ltrim($value, '/') === $name) return true;
            return str_contains($value, $name) || str_contains($value, rawurlencode($name));
        };

        foreach ($pdo->query('SELECT image, description, long_description FROM projects') as $row) {
            $value = (string)($row['image'] ?? '');
            if ($value === $image || ltrim($value, '/') === $name) return true;
            if ($matches($row['description'] ?? '') || $matches($row['long_description'] ?? '')) return true;
        }
        foreach ($pdo->query('SELECT images FROM project_galleries') as $row) {
            foreach (json_decode($row['images'] ?? '[]', true) ?: [] as $item) {
                if (($item['src'] ?? '') === $image || ltrim((string)($item['src'] ?? ''), '/') === $name) return true;
            }
        }
        foreach ($pdo->query('SELECT content FROM posts') as $row) {
            if ($matches($row['content'] ?? '')) return true;
        }
        foreach ($pdo->query('SELECT value FROM settings') as $row) {
            if ($matches($row['value'] ?? '')) return true;
        }
        return false;
    }
}
