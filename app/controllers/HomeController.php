<?php

class HomeController extends Controller
{
    public function index()
    {
        $data = [
            'title' => 'Home',
            'seoKey' => 'page.home',
            'metaDescription' => 'Portfolio de Vinicius Henrique - Desenvolvimento Web',
            'projects' => $this->getProjects()
        ];

        $this->view('home', $data);
    }

    private function getProjects()
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->query("SELECT  id, image, category, title, slug FROM projects WHERE status = 'published' ORDER BY " . ProjectDisplay::ORDER_SQL . " LIMIT 3");
            $projects = $stmt->fetchAll();
        } catch (Exception $e) {
            $projects = [];
        }
        
        // Mapear para adicionar "num" formatado e url
        $result = [];
        foreach ($projects as $index => $p) {
            $result[] = [
                'id' => $p['id'],
                'num' => str_pad($index + 1, 2, '0', STR_PAD_LEFT),
                'title' => $p['title'],
                'category' => $p['category'],
                'image' => (filter_var($p['image'] ?? '', FILTER_VALIDATE_URL)) ? $p['image'] : uploads('/' . ltrim($p['image'] ?? '', '/')),
                'image_attrs' => Media::srcset((string)($p['image'] ?? '')),
                'url' => url('projects/show/' . ($p['slug'] ?? ''))
            ];
        }
        
        return $result;
    }
}
