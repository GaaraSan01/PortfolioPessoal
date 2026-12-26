<?php

/** Destaques e ordem de exibição dos projetos. */
class ProjectDisplay
{
    const ORDER_SQL = "COALESCE((SELECT d.featured FROM project_display d WHERE d.project_id = projects.id), 0) DESC,
        COALESCE((SELECT NULLIF(d.sort_order, 0) FROM project_display d WHERE d.project_id = projects.id), 100000) ASC,
        projects.created_at DESC";

    public static function get(PDO $pdo, $id): array
    {
        if (!$id) return ['featured' => 0, 'sort_order' => 0];
        $stmt = $pdo->prepare('SELECT featured, sort_order FROM project_display WHERE project_id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? ['featured' => (int)$row['featured'], 'sort_order' => (int)$row['sort_order']] : ['featured' => 0, 'sort_order' => 0];
    }

    public static function save(PDO $pdo, $id, int $featured, int $order): void
    {
        self::delete($pdo, $id);
        if (!$featured && !$order) return;
        $pdo->prepare('INSERT INTO project_display (project_id, featured, sort_order) VALUES (?, ?, ?)')
            ->execute([$id, $featured ? 1 : 0, $order]);
    }

    public static function delete(PDO $pdo, $id): void
    {
        $pdo->prepare('DELETE FROM project_display WHERE project_id = ?')->execute([$id]);
    }
}
