<?php

/** Gera um ZIP com os dados do site e as imagens, sem depender da extensão zip. */
class Backup
{
    private $file;
    private array $entries = [];

    public static function create(PDO $pdo): string
    {
        $path = tempnam(sys_get_temp_dir(), 'portfolio-backup-');
        if ($path === false) throw new RuntimeException('Não foi possível criar o arquivo temporário.');
        try {
            $backup = new self($path);
            $tables = ['projects', 'posts', 'project_galleries', 'project_display', 'settings', 'contact_messages'];
            $data = [];
            $pdo->beginTransaction();
            try {
                foreach ($tables as $table) {
                    $data[$table] = $pdo->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            $backup->add('database.json', json_encode([
                'created_at' => date('c'),
                'tables' => $data,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            if (is_dir(UPLOADS_PATH)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator(UPLOADS_PATH, FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->isLink()) continue;
                    $relative = substr($file->getPathname(), strlen(UPLOADS_PATH) + 1);
                    $content = file_get_contents($file->getPathname());
                    if ($content === false) throw new RuntimeException('Não foi possível ler uma imagem.');
                    $backup->add('uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative), $content);
                }
            }
            $backup->finish();
            return $path;
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    private const COLUMNS = [
        'projects' => ['id', 'slug', 'title', 'category', 'year', 'image', 'description', 'long_description', 'technologies', 'url', 'status', 'created_at'],
        'posts' => ['id', 'slug', 'title', 'date', 'date_iso', 'excerpt', 'content', 'reading_time', 'status', 'created_at'],
        'project_galleries' => ['project_id', 'mode', 'images'],
        'project_display' => ['project_id', 'featured', 'sort_order'],
        'settings' => ['name', 'value'],
        'contact_messages' => ['id', 'name', 'email', 'phone', 'message', 'email_sent', 'is_read', 'created_at'],
    ];

    /** Restaura um backup somente em um site sem conteúdo, preservando a conta de administrador. */
    public static function restore(PDO $pdo, string $path): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new DomainException('O servidor precisa da extensão ZIP do PHP para restaurar backups.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new DomainException('Não foi possível abrir o arquivo ZIP.');
        }
        $lock = null;
        $written = [];
        try {
            $files = [];
            $total = 0;
            if ($zip->numFiles > 5000) throw new DomainException('O backup contém arquivos demais.');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (!$entry) throw new DomainException('Backup inválido.');
                $name = $entry['name'];
                $total += $entry['size'];
                if ($total > 100 * 1024 * 1024) throw new DomainException('O conteúdo do backup excede 100 MB.');
                if ($name === 'uploads/' || $name === 'uploads/thumbs/' || $name === 'uploads/.gitkeep') continue;
                if ($name === 'database.json') continue;
                if (!preg_match('~^uploads/(?:thumbs/)?([^/\\\\]+)$~D', $name, $m) || !Media::validName($m[1])) {
                    throw new DomainException('O backup contém um arquivo não permitido.');
                }
                $relative = substr($name, strlen('uploads/'));
                if (isset($files[$relative])) throw new DomainException('O backup contém arquivos duplicados.');
                $files[$relative] = $i;
            }

            $dbEntry = $zip->statName('database.json');
            if (!$dbEntry || $dbEntry['size'] > 20 * 1024 * 1024) {
                throw new DomainException('O arquivo database.json está ausente ou é grande demais.');
            }
            $data = json_decode((string)$zip->getFromName('database.json'), true);
            $tables = $data['tables'] ?? null;
            if (!is_array($tables)) throw new DomainException('Os dados do backup são inválidos.');
            foreach ($tables as $table => $rows) {
                if (!isset(self::COLUMNS[$table]) || !is_array($rows)) {
                    throw new DomainException('O backup contém uma tabela inválida.');
                }
                foreach ($rows as $row) {
                    if (!is_array($row) || !$row) throw new DomainException('O backup contém um registro inválido.');
                    foreach ($row as $column => $value) {
                        if (!in_array($column, self::COLUMNS[$table], true)
                            || !(is_string($value) || is_int($value) || is_float($value) || $value === null)) {
                            throw new DomainException('O backup contém um campo inválido.');
                        }
                    }
                }
            }

            $lock = @fopen(UPLOADS_PATH, 'r');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new DomainException('Não foi possível iniciar a restauração. Tente novamente.');
            }

            $pdo->beginTransaction();
            foreach (array_keys(self::COLUMNS) as $table) {
                if ((int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() > 0) {
                    throw new DomainException('A restauração só pode ser feita em um site sem conteúdo. Os dados atuais foram preservados.');
                }
                foreach ($tables[$table] ?? [] as $row) {
                    $columns = implode(', ', array_map(fn($c) => "`$c`", array_keys($row)));
                    $marks = implode(', ', array_fill(0, count($row), '?'));
                    $pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($marks)")->execute(array_values($row));
                }
            }

            foreach ($files as $relative => $index) {
                $content = $zip->getFromIndex($index);
                if ($content === false || @getimagesizefromstring($content) === false) {
                    throw new DomainException('O backup contém uma imagem inválida.');
                }
                $target = UPLOADS_PATH . '/' . $relative;
                $dir = dirname($target);
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new RuntimeException('Não foi possível criar a pasta de imagens.');
                }
                if (is_link($dir) || is_link($target)) {
                    throw new DomainException('Caminho de imagem inválido.');
                }
                if (file_exists($target)) {
                    if (is_file($target) && hash_file('sha256', $target) === hash('sha256', $content)) continue;
                    throw new DomainException('Já existe uma imagem diferente com o nome ' . basename($relative) . '.');
                }
                $out = @fopen($target, 'xb');
                if (!$out) throw new RuntimeException('Não foi possível gravar uma imagem.');
                $written[] = $target;
                $ok = fwrite($out, $content) === strlen($content);
                fclose($out);
                if (!$ok) throw new RuntimeException('Não foi possível gravar uma imagem.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($written as $file) @unlink($file);
            throw $e;
        } finally {
            $zip->close();
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function __construct(string $path)
    {
        $this->file = fopen($path, 'wb');
        if (!$this->file) throw new RuntimeException('Não foi possível abrir o arquivo temporário.');
    }

    private function write(string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($this->file, substr($data, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('Erro ao gravar o backup.');
            $offset += $written;
        }
    }

    private function add(string $name, string $content): void
    {
        if (count($this->entries) >= 65535) throw new RuntimeException('Arquivos demais para um único backup.');
        $crc = crc32($content);
        $size = strlen($content);
        $compressed = gzdeflate($content, 6);
        $method = 8;
        if ($compressed === false || strlen($compressed) >= $size) {
            $compressed = $content;
            $method = 0;
        }
        $csize = strlen($compressed);
        $offset = ftell($this->file);
        if ($offset + $csize > 0xFFFFFFFF) throw new RuntimeException('Backup muito grande.');
        $time = (int)((date('G') << 11) | (date('i') << 5) | (date('s') >> 1));
        $date = (int)(((date('Y') - 1980) << 9) | (date('n') << 5) | date('j'));

        $this->write(pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $time, $date, $crc, $csize, $size, strlen($name), 0));
        $this->write($name);
        $this->write($compressed);
        $this->entries[] = compact('name', 'crc', 'size', 'csize', 'method', 'time', 'date', 'offset');
    }

    private function finish(): void
    {
        $start = ftell($this->file);
        foreach ($this->entries as $e) {
            $this->write(pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20, 20, 0x0800, $e['method'], $e['time'], $e['date'],
                $e['crc'], $e['csize'], $e['size'], strlen($e['name']),
                0, 0, 0, 0, 0, $e['offset']
            ));
            $this->write($e['name']);
        }
        $size = ftell($this->file) - $start;
        $count = count($this->entries);
        $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $size, $start, 0));
        fclose($this->file);
    }
}
