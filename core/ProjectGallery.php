<?php

/** Imagens adicionais de cada projeto e forma de exibição na página pública. */
class ProjectGallery
{
    const MAX_IMAGES = 20;

    public static function get(PDO $pdo, $projectId): array
    {
        if (!$projectId) {
            return ['mode' => 'grid', 'images' => []];
        }
        $stmt = $pdo->prepare('SELECT mode, images FROM project_galleries WHERE project_id = ?');
        $stmt->execute([$projectId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['mode' => 'grid', 'images' => []];
        }
        return [
            'mode' => $row['mode'] === 'slider' ? 'slider' : 'grid',
            'images' => json_decode($row['images'] ?? '[]', true) ?: [],
        ];
    }

    public static function save(PDO $pdo, $projectId, array $gallery): void
    {
        self::delete($pdo, $projectId);
        if (!$gallery['images'] && $gallery['mode'] === 'grid') {
            return;
        }
        $stmt = $pdo->prepare('INSERT INTO project_galleries (project_id, mode, images) VALUES (?, ?, ?)');
        $stmt->execute([
            $projectId,
            $gallery['mode'] === 'slider' ? 'slider' : 'grid',
            json_encode(array_values($gallery['images']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    public static function delete(PDO $pdo, $projectId): void
    {
        $pdo->prepare('DELETE FROM project_galleries WHERE project_id = ?')->execute([$projectId]);
    }

    public static function url(string $image): string
    {
        return self::isExternal($image) ? $image : uploads(ltrim($image, '/'));
    }

    public static function isExternal(string $image): bool
    {
        return filter_var($image, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string)parse_url($image, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public static function uses(PDO $pdo, string $image): bool
    {
        foreach ($pdo->query('SELECT images FROM project_galleries') as $row) {
            foreach (json_decode($row['images'] ?? '[]', true) ?: [] as $item) {
                if (($item['src'] ?? '') === $image) {
                    return true;
                }
            }
        }
        return false;
    }
}
